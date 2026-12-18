<?php

declare(strict_types=1);

namespace App\Services\Admin\Models;

use App\Exceptions\Admin\ModelLifecycleException;
use App\Models\Admin\SuperAdmin;
use App\Models\Ai\ModelCatalog;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Models\Operations\ModelLifecycle;
use Carbon\CarbonInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Deprecating, retiring and restoring models for a super admin: the domain
 * rules live in `ModelLifecycle`; this adds the audit trail and turns a
 * refusal into the 409 the API answers with.
 */
class SuperAdminModelLifecycleService
{
    public function __construct(
        private readonly ModelLifecycle $lifecycle,
        private readonly AdminAudit $audit,
    ) {}

    public function deprecate(SuperAdmin $actor, ModelCatalog $model, string $replacementSlug, CarbonInterface $retiresAt, string $reason): ModelCatalog
    {
        $before = ['retires_at' => $model->retires_at?->toIso8601String(), 'replacement_slug' => $model->replacement_slug];

        $model = $this->attempt(fn (): ModelCatalog => $this->lifecycle->deprecate($model, $replacementSlug, $retiresAt));

        $this->audit->record($actor, 'models.deprecated', $model, $before, [
            'retires_at' => $retiresAt->toIso8601String(),
            'replacement_slug' => $replacementSlug,
        ], $reason);

        return $model;
    }

    /**
     * @return array{replacement: ?string, agents: int, preferences: int, workspaces: int, orb_settings: int}
     */
    public function retire(SuperAdmin $actor, ModelCatalog $model, ?string $replacementSlug, string $reason): array
    {
        $summary = $this->attempt(fn (): array => $this->lifecycle->retire($model, $replacementSlug));

        $this->audit->record($actor, 'models.retired', $model, ['is_active' => true], $summary, $reason);

        return $summary;
    }

    /**
     * Retire every model whose date has come, recording each in the audit log as the scheduler's doing.
     *
     * @return array{retired: array<string, array{replacement: ?string, agents: int, preferences: int, workspaces: int, orb_settings: int}>, failed: array<string, string>}
     */
    public function retireDue(): array
    {
        $result = $this->lifecycle->retireDue();

        foreach ($result['retired'] as $slug => $summary) {
            $this->audit->record(null, 'models.retired', ModelCatalog::query()->where('slug', $slug)->first(), ['is_active' => true], $summary, 'Its retirement date came.', 'scheduler');
        }

        return $result;
    }

    public function restore(SuperAdmin $actor, ModelCatalog $model, string $reason): ModelCatalog
    {
        $before = ['is_active' => $model->is_active, 'retires_at' => $model->retires_at?->toIso8601String(), 'replacement_slug' => $model->replacement_slug];

        $model = $this->attempt(fn (): ModelCatalog => $this->lifecycle->restore($model));

        $this->audit->record($actor, 'models.restored', $model, $before, ['is_active' => true], $reason);

        return $model;
    }

    /**
     * What retiring the model would move, for the confirmation screen.
     *
     * @return array{agents: int, preferences: int, workspaces: int, orb_settings: int}
     */
    public function usage(ModelCatalog $model): array
    {
        return $this->lifecycle->usage($model);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     *
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (ModelLifecycleException $e) {
            throw new HttpException(409, $e->getMessage(), $e);
        }
    }
}
