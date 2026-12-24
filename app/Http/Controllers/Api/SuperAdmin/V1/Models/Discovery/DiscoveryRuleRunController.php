<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Http\Requests\Admin\AdminRequest;
use App\Http\Resources\Admin\Models\Discovery\ProviderModelImportResource;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelImport;
use App\Models\Admin\ProviderModelImportRule;
use App\Services\Admin\Models\Discovery\ProviderModelRuleRunner;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class DiscoveryRuleRunController
{
    /**
     * Applies a rule now, to everything available that it matches.
     */
    public function store(AdminRequest $request, ProviderModelImportRule $rule, ProviderModelRuleRunner $runner): JsonResponse
    {
        abort_if($rule->superAdmin === null, Response::HTTP_CONFLICT, 'The admin who made this rule no longer exists. Save it again under your name.');

        $import = $runner->run($rule);

        return $import instanceof ProviderModelImport
            ? ApiResponse::success(new ProviderModelImportResource($import)->resolve($request), 'Rule applied.', $import->status->isFinished() ? Response::HTTP_OK : Response::HTTP_ACCEPTED)
            : ApiResponse::success(null, 'Nothing available matches this rule right now.');
    }
}
