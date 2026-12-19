<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Actions\Artifacts\StoreArtifact;
use App\Contracts\Channels\DownloadsFiles;
use App\Data\Ai\AiCallRequest;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\CollectedFiles;
use App\Data\Channels\InboundMessage;
use App\Enums\Artifacts\ArtifactOrigin;
use App\Models\Artifacts\Artifact;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Artifacts\OfficeText;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Responses\TranscriptionResponse;
use Laravel\Ai\Transcription;
use RuntimeException;
use Throwable;

/**
 * Read the files sent with a channel message, once someone is there to answer it: images, documents and text are kept for the model, and voice notes become text.
 *
 * What a file is comes from its bytes, never from what the service says. What can't be read is named, so the answer can say so.
 */
final readonly class ChannelFiles
{
    private const int MAX_FILES = 10;

    /** How long a message's files may take to fetch in all. */
    private const int SECONDS = 60;

    /** @var array<string, string> */
    private const array OFFICE_TYPES = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    ];

    public function __construct(
        private ChannelManager $channels,
        private StoreArtifact $store,
        private AiCalls $calls,
        private CreditGate $credits,
    ) {}

    /** Read them. */
    public function collect(ChannelConversation $conversation, InboundMessage $inbound, ?User $sender = null): CollectedFiles
    {
        $files = [];
        $skipped = [];
        $transcripts = [];
        $deadline = microtime(true) + self::SECONDS;

        foreach ($inbound->files as $index => $file) {
            try {
                $bytes = $index < self::MAX_FILES && microtime(true) < $deadline ? $this->fetch($conversation, $file) : '';
            } catch (Throwable $exception) {
                report($exception);
                $bytes = '';
            }

            $type = $bytes === '' ? '' : $this->typeOf($bytes, $file);

            if (str_starts_with($type, 'audio/')) {
                $words = $this->transcribe($conversation, $bytes, $file, $type, $sender);
                $words === null ? $skipped[] = $file->name : $transcripts[] = $words;
            } elseif ($this->isReadable($type)) {
                $artifact = $this->store->handle($conversation->workspace, $this->safeName($file->name), $type, $bytes, ArtifactOrigin::Uploaded, $sender, subject: $conversation, metadata: ['channel' => $conversation->account->kind->value]);
                $files[$artifact->id] = $this->safeName($file->name);
            } else {
                $skipped[] = $file->name;
            }
        }

        return new CollectedFiles($files, $skipped, $transcripts);
    }

    /** Get a file's bytes, refusing one over the size limit. */
    private function fetch(ChannelConversation $conversation, ChannelFile $file): string
    {
        $max = config()->integer('artifacts.max_upload_kilobytes') * 1024;

        if ($file->size !== null && $file->size > $max) {
            return '';
        }

        $driver = $this->channels->for($conversation->account->kind);
        $bytes = match (true) {
            $file->stored !== null => (string) Storage::disk(config()->string('artifacts.disk'))->get($file->stored),
            $driver instanceof DownloadsFiles => $driver->download($conversation->account, $file),
            default => throw new RuntimeException('This channel can\'t fetch files.'),
        };

        return strlen($bytes) > $max ? '' : $bytes;
    }

    /** Tell what a file is from its bytes; the service's word only settles what a container holds. */
    private function typeOf(string $bytes, ChannelFile $file): string
    {
        $type = (string) new finfo(FILEINFO_MIME_TYPE)->buffer($bytes);
        $extension = mb_strtolower(pathinfo($file->name, PATHINFO_EXTENSION));

        return match (true) {
            in_array($type, ['application/ogg', 'video/webm', 'video/mp4', 'video/3gpp', 'application/octet-stream'], true) && str_starts_with((string) $file->mimeType, 'audio/') => Cast::string(strtok((string) $file->mimeType, ';')),
            in_array($type, ['application/zip', 'application/octet-stream'], true) && str_starts_with($bytes, "PK\x03\x04") => self::OFFICE_TYPES[$extension] ?? $type,
            default => $type,
        };
    }

    /** Determine whether a model can work with a kind of file. */
    private function isReadable(string $type): bool
    {
        return in_array($type, [...Artifact::IMAGE_MIME_TYPES, ...Artifact::TEXT_MIME_TYPES, 'application/pdf'], true) || OfficeText::reads($type);
    }

    /** Get the words of a voice note, or null when it can't be heard. */
    private function transcribe(ChannelConversation $conversation, string $bytes, ChannelFile $file, string $type, ?User $sender): ?string
    {
        if (blank(config('ai.default_for_transcription'))) {
            return null;
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'voice-'.bin2hex(random_bytes(16));
        file_put_contents($path, $bytes);

        try {
            $this->credits->assertCanSpend($conversation->workspace);
            $outcome = $this->calls->run(
                new AiCallRequest($conversation->workspace, 'channel_transcription', userId: $sender?->id, provider: config()->string('ai.default_for_transcription'), providerModel: config()->string('ai.transcription_model', '') ?: null, reason: 'Voice message'),
                fn (array $providers): TranscriptionResponse => Transcription::fromUpload(new UploadedFile($path, $this->safeName($file->name), $type, null, true))->timeout(60)->generate((string) array_key_first($providers), array_first($providers) ?: null),
            );
        } catch (Throwable $exception) {
            report($exception);

            return null;
        } finally {
            File::delete($path);
        }

        $words = trim($outcome->result->text);

        return $words === '' ? null : $words;
    }

    /** Get a file's name without any folders. */
    private function safeName(string $name): string
    {
        $name = trim(basename(str_replace('\\', '/', $name)));

        return $name === '' ? 'file' : mb_substr($name, 0, 200);
    }
}
