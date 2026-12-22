<?php

declare(strict_types=1);

namespace App\Actions\Knowledge;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Knowledge\KnowledgeSource;
use App\Services\Knowledge\Sources\KnowledgeReaders;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Rename a knowledge source or change what it reads; new settings start it over from scratch. */
final readonly class UpdateKnowledgeSource
{
    public function __construct(
        private KnowledgeReaders $readers,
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
        $rules = ['name' => ['sometimes', 'string', 'max:120']];

        if (array_key_exists('config', $data)) {
            $rules = [...$rules, 'config' => ['array'], ...$this->readers->for($source->type)->configRules()];
        }

        Validator::make($data, $rules)->validate();

        $source->fill(array_intersect_key($data, array_flip(['name', 'config'])));
        $configChanged = $source->isDirty('config');
        $credential = $source->credential;

        // Choosing what is read through someone's personal account is theirs alone.
        if ($configChanged && $credential?->scope === ConnectorCredentialScope::Personal && $credential->created_by !== $user->id) {
            throw ValidationException::withMessages(['config' => "This source reads through another member's personal account, so only they can change what it reads."]);
        }

        $source->save();

        if ($configChanged) {
            $source->chunks()->delete();
            $source->forceFill(['sync_cursor' => null])->save();
            $this->sync->handle($source);
        }

        return $source;
    }
}
