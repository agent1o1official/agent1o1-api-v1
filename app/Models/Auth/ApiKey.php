<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Enums\Auth\ApiKeyAbility;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Override;

/**
 * A key a workspace gives to its own code, to call the public API.
 *
 * Keys look like a1o1_live_ plus 32 random characters and a 6-character
 * checksum, so secret scanners can spot a leaked key and a mistyped one is
 * refused without a database lookup. Only the key's hash is stored.
 *
 * @property list<string> $abilities
 * @property ?CarbonImmutable $last_used_at
 * @property ?CarbonImmutable $expires_at
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'name', 'hashed_key', 'abilities', 'expires_at'])]
#[Hidden(['hashed_key'])]
class ApiKey extends Model
{
    use HasUuids;

    public const string PREFIX = 'a1o1_live_';

    public const string PATTERN = '/^a1o1_live_[0-9A-Za-z]{38}$/';

    private const string BASE62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    #[Override]
    protected $attributes = [
        'last_used_at' => null,
        'expires_at' => null,
    ];

    /** Make a new plain-text key. */
    public static function generate(): string
    {
        $secret = Str::random(32);

        return self::PREFIX.$secret.self::checksum($secret);
    }

    /** Get the hash a key is stored and looked up by. */
    public static function hash(string $plainTextKey): string
    {
        return hash('sha256', $plainTextKey);
    }

    /** Determine whether a key claiming the current format has an intact checksum. */
    public static function hasValidChecksum(string $plainTextKey): bool
    {
        if (preg_match(self::PATTERN, $plainTextKey) !== 1) {
            return false;
        }

        return hash_equals(self::checksum(substr($plainTextKey, strlen(self::PREFIX), 32)), substr($plainTextKey, -6));
    }

    /**
     * Get the workspace the key belongs to.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** Determine whether the key may do something. */
    public function hasAbility(ApiKeyAbility $ability): bool
    {
        return in_array(ApiKeyAbility::All->value, $this->abilities, true) || in_array($ability->value, $this->abilities, true);
    }

    /** Determine whether the key has run out. */
    public function isExpired(): bool
    {
        return $this->expires_at?->isPast() ?? false;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'abilities' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** Get the 6-character base62 CRC32 checksum of a key's secret. */
    private static function checksum(string $secret): string
    {
        $value = crc32($secret);
        $encoded = '';

        do {
            $encoded = self::BASE62[$value % 62].$encoded;
            $value = intdiv($value, 62);
        } while ($value > 0);

        return str_pad($encoded, 6, '0', STR_PAD_LEFT);
    }
}
