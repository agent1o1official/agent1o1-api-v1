<?php

declare(strict_types=1);

namespace App\Services\Runtime\Memory;

use App\Models\Runtime\Memory;
use App\Models\Runtime\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * The facts a host remembers about a member, under its memory scope: saved, forgotten, searched, and the latest ones put into instructions.
 */
final class MemoryStore
{
    public const int MAX_KEY_CHARS = 64;

    public const int MAX_VALUE_CHARS = 500;

    /** Save or update a fact, getting what to tell the model. */
    public function remember(Session $session, string $scope, string $key, string $value, string $type = 'fact'): string
    {
        $key = Str::limit(Str::squish($key), self::MAX_KEY_CHARS, '');
        $value = trim($value);
        $value = mb_strlen($value) > self::MAX_VALUE_CHARS ? rtrim(mb_substr($value, 0, self::MAX_VALUE_CHARS - 1)).'…' : $value;

        if ($key === '' || $value === '') {
            return 'Nothing was saved: both a key and a value are needed.';
        }

        $existing = $this->query($session, $scope)->where('key', $key)->exists();

        if (! $existing && $this->query($session, $scope)->count() >= config()->integer('runtime.memory.max_memories')) {
            return 'Nothing was saved: too many facts are already remembered. Update an existing key, or forget one first.';
        }

        Memory::query()->updateOrCreate(
            ['scope' => $scope, 'user_id' => $session->user_id, 'key' => $key],
            ['workspace_id' => $session->workspace_id, 'value' => $value, 'type' => Str::limit(Str::squish($type), 32, '') ?: 'fact', 'session_id' => $session->id],
        );

        return "Remembered {$key}.";
    }

    /** Delete a fact, getting what to tell the model. */
    public function forget(Session $session, string $scope, string $key): string
    {
        return $this->query($session, $scope)->where('key', $key)->delete() > 0 ? "Forgot {$key}." : "Nothing is remembered under {$key}.";
    }

    /**
     * Search facts by words in their key or value.
     *
     * @return Collection<int, Memory>
     */
    public function search(Session $session, string $scope, string $terms, int $limit = 20): Collection
    {
        $words = array_values(array_filter(preg_split('/\s+/', mb_strtolower(trim($terms))) ?: [], fn (string $word): bool => $word !== ''));

        return $this->query($session, $scope)
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->orWhereRaw('lower(key) like ?', ['%'.addcslashes($word, '\\%_').'%'])->orWhereRaw('lower(value) like ?', ['%'.addcslashes($word, '\\%_').'%']);
                }
            })
            ->latest('updated_at')
            ->limit($limit)
            ->get();
    }

    /** Count the facts. */
    public function count(Session $session, string $scope): int
    {
        return $this->query($session, $scope)->count();
    }

    /** Get the latest facts as an instructions section, or null when there are none. */
    public function forInstructions(Session $session, string $scope): ?string
    {
        $memories = $this->query($session, $scope)->latest('updated_at')->limit(config()->integer('runtime.memory.injected_memories'))->get();

        if ($memories->isEmpty()) {
            return null;
        }

        return "What you remember about this person (use remember to update, forget to remove):\n".$memories->map(fn (Memory $memory): string => "- {$memory->key}: {$memory->value}")->implode("\n");
    }

    /**
     * Get the facts of a scope for the session's member.
     *
     * @return Builder<Memory>
     */
    private function query(Session $session, string $scope): Builder
    {
        return Memory::query()->where('workspace_id', $session->workspace_id)->where('scope', $scope)->where('user_id', $session->user_id);
    }
}
