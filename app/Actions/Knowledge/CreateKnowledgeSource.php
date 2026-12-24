<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Enums\Knowledge\KnowledgeSourceStatus;
use App\Enums\Knowledge\KnowledgeSourceType;
use App\Jobs\Knowledge\SyncKnowledgeSourceJob;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\ConnectedAccounts;
use App\Services\Knowledge\Sources\KnowledgeReaders;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Add a web page or app the knowledge base keeps in sync, and start its first sync. */
final readonly class CreateKnowledgeSource
{
    public function __construct(
        private KnowledgeReaders $readers,
        private ConnectedAccounts $accounts,
    ) {}

    /**
     * Add the source; its settings are checked against its kind.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function handle(Workspace $workspace, User $user, KnowledgeSourceType $type, array $data, bool $private): KnowledgeSource
    {
        Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            // Collection names appear in URLs, and the "artifacts:" prefix is kept for agents' exported files.
            'collection' => ['nullable', 'string', 'max:100', 'not_regex:/\/|^artifacts:/i'],
            'credential_id' => ['nullable', 'string'],
            'config' => ['nullable', 'array'],
            ...$this->readers->for($type)->configRules(),
        ])->validate();

        if (KnowledgeSource::query()->where('workspace_id', $workspace->id)->count() >= config()->integer('knowledge.sources.max_per_workspace', 200)) {
            throw ValidationException::withMessages(['type' => 'This workspace has reached its limit of synced sources.']);
        }

        $connector = $type->connector();
        $credentialId = $data['credential_id'] ?? null;
        $credential = $connector === null ? null : $this->accounts->pick($workspace, $user, $connector, is_string($credentialId) ? $credentialId : null);
        $collection = $data['collection'] ?? null;

        $source = KnowledgeSource::query()->create([
            'workspace_id' => $workspace->id,
            'owner_id' => $private ? $user->id : null,
            'created_by' => $user->id,
            'collection' => is_string($collection) && $collection !== '' ? $collection : ($private ? 'personal' : 'default'),
            'type' => $type,
            'name' => $data['name'],
            'config' => is_array($data['config'] ?? null) ? $data['config'] : [],
            'connector_credential_id' => $credential?->id,
            'status' => KnowledgeSourceStatus::Pending,
        ]);

        dispatch(new SyncKnowledgeSourceJob($source->id));

        return $source;
    }
}
