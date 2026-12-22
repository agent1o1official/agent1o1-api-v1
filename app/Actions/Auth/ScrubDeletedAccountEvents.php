<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\Auth\AuthEvent;
use App\Models\Auth\AuthEventLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

/** Strip the personal data left behind by accounts deleted before deleting stripped it. */
final readonly class ScrubDeletedAccountEvents
{
    /**
     * Count the security log entries and sessions that still identify a deleted account, and strip them if told to.
     *
     * @return array{events: int, sessions: int}
     */
    public function handle(bool $scrub = false): array
    {
        $eventIds = [];

        AuthEventLog::query()
            ->where('event', AuthEvent::AccountDeleted)
            ->whereNull('user_id')
            ->whereNotNull('email')
            ->lazyById(100)
            ->each(function (AuthEventLog $deletion) use (&$eventIds): void {
                $eventIds += array_fill_keys($this->entriesOf((string) $deletion->email, $deletion->created_at), true);
            });

        $sessions = Passport::token()->newQuery()
            ->whereNotIn('user_id', DB::table('users')->select('id'))
            ->where(fn (Builder $query): Builder => $query->whereNotNull('ip_address')->orWhereNotNull('user_agent'));

        $found = ['events' => count($eventIds), 'sessions' => (clone $sessions)->count()];

        if ($scrub) {
            foreach (array_chunk(array_keys($eventIds), 500) as $ids) {
                AuthEventLog::query()->whereKey($ids)->update(['email' => null, 'ip_address' => null, 'user_agent' => null, 'context' => null]);
            }

            $sessions->update(['ip_address' => null, 'user_agent' => null]);
        }

        return $found;
    }

    /**
     * Get the ids of the entries a deleted account left, under its last email and the ones it moved from.
     *
     * Only entries no account holds, written no later than the deletion, so whoever uses the address now is left alone.
     *
     * @return list<string>
     */
    private function entriesOf(string $email, ?CarbonImmutable $until): array
    {
        $ids = [];
        $seen = [];
        $pending = [[$email, $until]];

        while ($pending !== []) {
            [$address, $before] = array_pop($pending);

            if (isset($seen[$address])) {
                continue;
            }

            $seen[$address] = true;

            $entries = AuthEventLog::query()
                ->whereNull('user_id')
                ->where('email', $address)
                ->when($before !== null, fn (Builder $query): Builder => $query->where('created_at', '<=', $before))
                ->get();

            foreach ($entries as $entry) {
                $ids[] = $entry->id;
                $previous = $entry->context['previous_email'] ?? null;

                if ($entry->event === AuthEvent::EmailChanged && is_string($previous)) {
                    $pending[] = [$previous, $entry->created_at];
                }
            }
        }

        return $ids;
    }
}
