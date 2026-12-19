<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Data\Ai\AiCallRequest;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Orb\Brand\OrbBrand;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Responses\TranscriptionResponse;
use Laravel\Ai\Transcription;

/** Turn a voice note into text for the chat box; nothing is sent or kept until the member sends it. */
final class TranscriptionController extends Controller
{
    /** Turn it into text. */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user, AiCalls $calls, CreditGate $credits): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        abort_unless(OrbBrand::hasVoice(), 403, 'Voice notes are switched off.');
        $request->validate(['audio' => ['required', 'file', 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/wav,audio/x-wav,audio/webm,video/webm,audio/ogg,application/ogg,audio/flac,video/mp4', 'max:25600']]);
        $audio = $request->file('audio');
        abort_unless($audio instanceof UploadedFile, 422);
        $credits->assertCanSpend($workspace);

        $outcome = $calls->run(
            new AiCallRequest($workspace, 'orb_transcription', userId: $user->id, provider: config()->string('ai.default_for_transcription'), providerModel: config()->string('ai.transcription_model', '') ?: null, reason: config()->string('orb.name').' voice note'),
            fn (array $providers): TranscriptionResponse => Transcription::fromUpload($audio)->timeout(120)->generate((string) array_key_first($providers), array_first($providers) ?: null),
        );

        return ApiResponse::success(['text' => trim($outcome->result->text)]);
    }
}
