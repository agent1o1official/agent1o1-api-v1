<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery;

use App\Enums\Admin\SuperAdminAbility;
use App\Http\Requests\Admin\AdminRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Admin\ProviderModelSavedFilter;
use App\Services\Admin\Models\Discovery\ProviderModelSettings;
use Symfony\Component\HttpFoundation\Response;

class DiscoveryRuleDeleteFilterController
{
    public function __construct(
        private readonly ProviderModelSettings $settings,
    ) {}

    /**
     * Anyone may delete a filter they saved; deleting someone else's needs `models.manage`.
     */
    public function destroy(AdminRequest $request, ProviderModelSavedFilter $filter): Response
    {
        $admin = $request->admin();

        abort_unless($filter->super_admin_id === $admin->getKey() || $admin->hasAbility(SuperAdminAbility::ModelsManage), Response::HTTP_FORBIDDEN);

        $this->settings->deleteFilter($admin, $filter);

        return ApiResponse::noContent();
    }
}
