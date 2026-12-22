<?php

declare(strict_types=1);

namespace App\Models\Orb;

use App\Enums\Orb\RuleEffect;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Something a member told Orb about one action, optionally only to one destination or to certain recipients: it may run without asking, must always ask, or must never happen.
 *
 * Rules that let an action run never cover payments, purchases, deletions or creating accounts.
 *
 * @property RuleEffect $effect
 * @property ?list<string> $recipients
 * @property bool $enabled
 * @property ?CarbonImmutable $last_used_at
 */
#[Fillable(['workspace_id', 'user_id', 'tool', 'effect', 'destination', 'recipients', 'description', 'enabled', 'last_used_at'])]
#[Table(name: 'orb_rules')]
class Rule extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['enabled' => true, 'effect' => 'allow'];

    /**
     * Determine whether it covers a call to its action with this destination and these recipients.
     *
     * A recipient entry is an address, or "@domain" for anyone there. A rule that lets
     * an action run covers a call only when everything it limits can be checked; a
     * rule that stops or asks covers it when any recipient matches, or none can be told.
     *
     * @param  list<string>  $recipients
     */
    public function covers(?string $destination, array $recipients): bool
    {
        $lets = $this->effect === RuleEffect::Allow;

        if ($this->destination !== null && ($destination === null ? $lets : ! str_contains(mb_strtolower($destination), mb_strtolower($this->destination)))) {
            return false;
        }

        if ($this->recipients === null || $this->recipients === []) {
            return true;
        }

        if ($recipients === []) {
            return ! $lets;
        }

        return $lets ? array_all($recipients, $this->names(...)) : array_any($recipients, $this->names(...));
    }

    /** Determine whether one of its recipient entries names this address. */
    private function names(string $recipient): bool
    {
        $recipient = mb_strtolower(trim($recipient));

        return array_any($this->recipients ?? [], fn (string $entry): bool => str_starts_with($entry, '@') ? str_ends_with($recipient, mb_strtolower($entry)) : $recipient === mb_strtolower($entry));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effect' => RuleEffect::class,
            'recipients' => 'array',
            'enabled' => 'boolean',
            'last_used_at' => 'datetime',
        ];
    }
}
