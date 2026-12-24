<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\DataExport;
use App\Models\Auth\User;
use App\Services\Auth\DataExports;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Let someone download a copy of their data. */
final class DataExportController extends Controller
{
    private const int LISTED = 10;

    /** List their latest requests. */
    public function index(#[CurrentUser] User $user): JsonResponse
    {
        return ApiResponse::success(['exports' => DataExport::query()->where('user_id', $user->id)->latest()->limit(self::LISTED)->get()->map($this->present(...))]);
    }

    /** Ask for a copy. */
    public function store(#[CurrentUser] User $user, DataExports $exports): JsonResponse
    {
        return ApiResponse::success(['export' => $this->present($exports->request($user))], "We're getting your data together. We'll email you when it's ready.", 202);
    }

    /** Download one that is ready. */
    public function show(DataExport $export, #[CurrentUser] User $user): StreamedResponse
    {
        abort_if($export->user_id !== $user->id, 404);
        abort_unless($export->isDownloadable(), 410, "This export isn't ready, or its time is up. Ask for a new one.");

        return Storage::disk($export->disk)->download((string) $export->path, 'agent1o1-data-'.$export->created_at?->toDateString().'.zip', ['Content-Type' => 'application/zip']);
    }

    /**
     * Get one as shown.
     *
     * @return array<string, mixed>
     */
    private function present(DataExport $export): array
    {
        return ['id' => $export->id, 'status' => $export->status->value, 'downloadable' => $export->isDownloadable(), 'size' => $export->size, 'expires_at' => $export->expires_at, 'created_at' => $export->created_at];
    }
}
