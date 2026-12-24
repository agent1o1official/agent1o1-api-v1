<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin\Concerns;

use App\Enums\Billing\ReferralRewardType;
use App\Exceptions\Admin\AdminRefused;
use App\Exceptions\Billing\ReferralRefused;
use App\Models\Billing\Plan;
use App\Models\Billing\ReferralProgram;
use App\Models\Billing\ReferralReward;
use App\Models\Billing\ReferralRule;
use App\Services\Integrations\Nodes\Cast;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What the referral commands share: reading `--set key=value`, the admin panel's own validation rules, and finding a record by the short id the lists print.
 *
 * A value of null, true, false or a number is read as one, dots reach into
 * nested settings, and fields that hold a list take commas. A plan's slug
 * stands in for its id. The short id is the end of the full one, since ids
 * made together start the same.
 */
trait ManagesReferrals
{
    /** Run a change, printing what was refused instead of throwing it. */
    protected function attempt(Closure $change): int
    {
        try {
            $result = $change();
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                foreach (Cast::strings($messages) as $message) {
                    $this->components->error("{$field}: {$message}");
                }
            }

            return self::FAILURE;
        } catch (AdminRefused|ReferralRefused $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        return $result === false ? self::FAILURE : self::SUCCESS;
    }

    /** Say why the command can't go on, getting false for its result. */
    protected function refuse(string $message): bool
    {
        $this->components->error($message);

        return false;
    }

    /** Get an option's text, or null when it is missing or empty. */
    protected function text(string $option): ?string
    {
        $value = $this->option($option);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** Get an argument's text, or null when it is missing or empty. */
    protected function named(string $argument): ?string
    {
        $value = $this->argument($argument);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** Get the reason to keep in the audit log. */
    protected function reason(): string
    {
        return $this->text('reason') ?? 'Run from the command line';
    }

    /** Get how many rows to list from the `--limit` option. */
    protected function limit(mixed $option): int
    {
        return max(1, min(500, Cast::int($option)));
    }

    /**
     * Read the `--set` options.
     *
     * @param  list<string>  $listFields  fields whose value is separated by commas
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    protected function settings(mixed $sets, array $listFields = []): array
    {
        $data = [];

        foreach (Cast::strings($sets) as $set) {
            if (! str_contains($set, '=')) {
                throw ValidationException::withMessages(['set' => "\"{$set}\" is not in key=value form."]);
            }

            [$key, $value] = array_map(trim(...), explode('=', $set, 2));
            $key = $key === 'plan' ? 'plan_id' : $key;

            Arr::set($data, $key, match (true) {
                in_array($key, $listFields, true) => $this->listOf($key, $value),
                $key === 'plan_id' && $value !== '' && $value !== 'null' => $this->planId($value),
                default => $this->read($value),
            });
        }

        return Cast::array($data);
    }

    /**
     * Check fields against rules, getting those that passed; a key no rule names is refused, so a typo isn't silently dropped.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $rules
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    protected function validated(array $fields, array $rules): array
    {
        if ($fields === []) {
            throw ValidationException::withMessages(['set' => 'Nothing to change: pass one or more --set key=value.']);
        }

        $unknown = array_diff(array_keys($fields), array_map(fn (string $key): string => Str::before($key, '.'), array_keys($rules)));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['set' => 'Unknown: '.implode(', ', $unknown).'.']);
        }

        return Cast::array(Validator::make($fields, $rules)->validate());
    }

    /**
     * Find a record by its id or the end of it, saying so when none or several match.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     *
     * @return ?TModel
     */
    protected function findById(Builder $query, ?string $id, string $label): ?Model
    {
        if ($id === null) {
            $this->components->error("Name the {$label} by its id, as the lists print it.");

            return null;
        }

        // PostgreSQL compares ids as uuids, so a part of one is matched as text.
        $matches = Str::isUuid($id)
            ? $query->whereKey($id)->get()
            : $query->whereRaw('cast(id as varchar(36)) like ?', ['%'.addcslashes(Str::lower($id), '\\%_')])->limit(2)->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $this->components->error($matches->isEmpty() ? "No {$label} matches \"{$id}\"." : "\"{$id}\" matches more than one {$label}. Use more of the id.");

        return null;
    }

    /** Find a programme by its id, the end of it, or its exact name. */
    protected function findProgram(?string $key): ?ReferralProgram
    {
        $named = $key === null ? null : ReferralProgram::query()->where('name', $key)->limit(2)->get();

        return $named?->count() === 1 ? $named->first() : $this->findById(ReferralProgram::query(), $key, 'programme');
    }

    /** Get the end of an id, which the lists print. */
    protected function shortId(string $id): string
    {
        return Str::substr($id, -8);
    }

    /** Say what a rule or reward gives. */
    protected function gives(ReferralRule|ReferralReward $given): string
    {
        return match ($given->reward) {
            ReferralRewardType::Credits => number_format((int) $given->credits).' credits',
            ReferralRewardType::PlanTime => "{$given->days} days of ".($given->plan->name ?? 'a deleted plan'),
            ReferralRewardType::InvoiceCredit => $given instanceof ReferralRule && $given->amount_percent !== null ? "{$given->amount_percent}% of the payment off the next invoice" : '$'.number_format((int) $given->amount_cents / 100, 2).' off the next invoice',
            ReferralRewardType::TrialDays => "{$given->days} more trial days",
        };
    }

    /** Read one value as the null, boolean or number it looks like. */
    private function read(string $value): mixed
    {
        return match (true) {
            $value === '', strtolower($value) === 'null' => null,
            strtolower($value) === 'true' => true,
            strtolower($value) === 'false' => false,
            is_numeric($value) => str_contains($value, '.') ? (float) $value : (int) $value,
            default => $value,
        };
    }

    /**
     * Read a list separated by commas.
     *
     * @return ?list<string>
     */
    private function listOf(string $key, string $value): ?array
    {
        if ($value === '' || strtolower($value) === 'null') {
            return null;
        }

        $items = array_values(array_filter(array_map(trim(...), explode(',', $value)), fn (string $item): bool => $item !== ''));

        return $key === 'referrer_plan_ids' ? array_map($this->planId(...), $items) : $items;
    }

    /** Get a plan's id from its slug; anything else is left for the rules to judge. */
    private function planId(string $plan): string
    {
        return Plan::query()->where('slug', $plan)->first()->id ?? $plan;
    }
}
