<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\User;
use Illuminate\Container\Attributes\Singleton;

/** The areas that keep something of a person's: each registers what it would give them. */
#[Singleton]
final class PersonalData
{
    /** @var list<PersonalDataSource> */
    private array $sources = [];

    /** Add an area. */
    public function register(PersonalDataSource $source): void
    {
        $this->sources[] = $source;
    }

    /**
     * Get everything that is the person's, by file name.
     *
     * @return array<string, array<array-key, mixed>>
     */
    public function of(User $user): array
    {
        return array_merge(...array_map(fn (PersonalDataSource $source): array => $source->personalData($user), $this->sources));
    }
}
