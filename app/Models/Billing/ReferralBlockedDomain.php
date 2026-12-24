<?php

declare(strict_types=1);

namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** An email domain whose sign-ups never count as referrals, on top of the known throwaway ones. */
#[Fillable(['domain', 'reason'])]
class ReferralBlockedDomain extends Model
{
    use HasUuids;

    /** Determine whether a domain, or the one it is under, is blocked. */
    public static function covers(string $domain): bool
    {
        $parts = explode('.', mb_strtolower($domain));
        $candidates = array_map(fn (int $from): string => implode('.', array_slice($parts, $from)), range(0, max(0, count($parts) - 2)));

        return self::query()->whereIn('domain', $candidates)->exists();
    }
}
