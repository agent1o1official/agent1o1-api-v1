<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Integrations\Credentials\ConnectedAccounts;
use App\Services\Knowledge\Sources\KnowledgeReaders;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Rename a knowledge source, or change what it reads or through which account; either starts it over from scratch. */
final readonly class UpdateKnowledgeSource
{
    public function __construct(
        private KnowledgeReaders $readers,
        private ConnectedAccounts $accounts,
        private SyncKnowledgeSource $sync,
    ) {}

    /**
     * Save the changes.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function handle(KnowledgeSource $source, array $data, User $user): KnowledgeSource
    {
        $rules = ['name' => ['sometimes', 'string', 'max:120'], 'credential_id' => ['sometimes', 'string']];

        if (array_key_exists('config', $data)) {
            $rules = [...$rules, 'config' => ['array'], ...$this->readers->for($source->type)->configRules()];
        }

        Validator::make($data, $rules)->validate();

        $source->fill(array_intersect_key($data, array_flip(['name', 'config'])));
        $configChanged = $source->isDirty('config');
        $connector = $source->type->connector();
        $credentialId = $data['credential_id'] ?? null;

        if ($connector !== null && is_string($credentialId) && $credentialId !== $source->connector_credential_id) {
            $source->credential()->associate($this->accounts->pick($source->workspace, $user, $connector, $credentialId));
        }

        $accountChanged = $source->isDirty('connector_credential_id');
        $credential = $source->credential;

        // Choosing what is read through someone's personal account is theirs alone.
        if ($configChanged && $credential?->scope === ConnectorCredentialScope::Personal && $credential->created_by !== $user->id) {
            throw ValidationException::withMessages(['config' => "This source reads through another member's personal account, so only they can change what it reads."]);
        }

        $source->save();

        if ($configChanged || $accountChanged) {
            $source->chunks()->delete();
            $source->forceFill(['sync_cursor' => null])->save();
            $this->sync->handle($source);
        }

        return $source;
    }
}
