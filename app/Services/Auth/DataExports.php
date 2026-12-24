<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\Auth\DataExportStatus;
use App\Jobs\Auth\BuildDataExportJob;
use App\Models\Auth\DataExport;
use App\Models\Auth\User;
use App\Notifications\Auth\DataExportReady;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Make the file someone downloads their data in, keep it for a week, then delete it. */
final readonly class DataExports
{
    public function __construct(private PersonalData $data) {}

    /** Ask for one, or get the one already being made. */
    public function request(User $user): DataExport
    {
        $waiting = DataExport::query()->where('user_id', $user->id)->where('status', DataExportStatus::Pending)->latest()->first();

        if ($waiting instanceof DataExport) {
            return $waiting;
        }

        $export = DataExport::query()->create(['user_id' => $user->id]);
        dispatch(new BuildDataExportJob($export->id))->afterCommit();

        return $export->refresh();
    }

    /** Make the file and tell the person. */
    public function build(DataExport $export): void
    {
        if ($export->status !== DataExportStatus::Pending) {
            return;
        }

        $temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR."data-export-{$export->id}.zip";

        try {
            $this->write($export->user, $temporary);
            $disk = config()->string('filesystems.default');
            $path = "data-exports/{$export->user_id}/{$export->id}.zip";
            $stream = fopen($temporary, 'r') ?: throw new RuntimeException('The export could not be read back.');
            Storage::disk($disk)->put($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            // The account may have been deleted while the file was being made, and nothing else would remove it.
            if (DataExport::query()->whereKey($export->id)->doesntExist()) {
                Storage::disk($disk)->delete($path);

                return;
            }

            $export->update(['status' => DataExportStatus::Ready, 'disk' => $disk, 'path' => $path, 'size' => filesize($temporary) ?: null, 'expires_at' => now()->addDays(config()->integer('auth.data_exports.keep_days'))]);
        } catch (Throwable $exception) {
            $export->update(['status' => DataExportStatus::Failed]);

            throw $exception;
        } finally {
            File::delete($temporary);
        }

        $export->user->notify(new DataExportReady($export));
    }

    /** Delete the files past their week, getting how many. */
    public function expire(): int
    {
        $expired = DataExport::query()->where('status', DataExportStatus::Ready)->where('expires_at', '<=', now())->get();

        foreach ($expired as $export) {
            if ($export->disk !== null && $export->path !== null) {
                Storage::disk($export->disk)->delete($export->path);
            }

            $export->update(['status' => DataExportStatus::Expired, 'path' => null]);
        }

        return $expired->count();
    }

    /** Write a file of JSON for each kind of data. */
    private function write(User $user, string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export could not be made.');
        }

        $files = $this->data->of($user);

        foreach ($files as $name => $rows) {
            $zip->addFromString("{$name}.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        }

        $zip->addFromString('README.txt', 'Your data from Agent1o1, as of '.now()->toDayDateTimeString()." UTC.\n\nEach file holds one kind of data:\n- ".implode("\n- ", array_map(fn (string $name): string => "{$name}.json", array_keys($files)))."\n\nWhat belongs to a workspace as a whole, such as run history, connected accounts and shared settings, is not here.\n");

        if (! $zip->close()) {
            throw new RuntimeException('The export could not be saved.');
        }
    }
}
