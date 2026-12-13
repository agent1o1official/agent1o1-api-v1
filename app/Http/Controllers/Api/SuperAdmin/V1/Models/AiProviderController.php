<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models;

use App\Http\Requests\Admin\AiProviderSettingRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\AiProviderSetting;
use App\Services\Admin\Models\ModelAdmin;
use App\Services\Ai\Providers\AiProviderSettings;
use Illuminate\Http\JsonResponse;

/** List providers with their settings and pauses, and change a provider's settings. */
final readonly class AiProviderController
{
    public function __construct(private ModelAdmin $models, private AiProviderSettings $settings) {}

    /** List every provider workspaces can bring a key for. */
    public function index(): JsonResponse
    {
        $rows = AiProviderSetting::query()->get()->keyBy('provider');
        $pauses = AiProviderPause::query()->get()->keyBy('provider');
        $providers = array_map(strval(...), array_keys(config()->array('byok.providers', [])));

        return ApiResponse::success(array_map(fn (string $provider): array => [
            'provider' => $provider,
            'label' => $this->settings->label($provider),
            'byok_enabled' => $this->settings->byokEnabled($provider),
            'connect_enabled' => $this->settings->connectEnabled($provider),
            'settings' => $rows->get($provider)?->toArray(),
            'paused' => $pauses->get($provider)?->only(['reason', 'paused_at']),
        ], $providers));
    }

    /** Change a provider's settings. */
    public function update(AiProviderSettingRequest $request, string $provider): JsonResponse
    {
        return ApiResponse::success($this->models->setProvider($request->admin(), $provider, $request->settings())->toArray());
    }
}
