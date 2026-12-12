<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** What running a step changes, from nothing to something that can't be undone. */
enum ActionEffect: string
{
    case Read = 'read';
    case Write = 'write';
    case External = 'external';
    case Destructive = 'destructive';

    /** Get the strongest of several effects. */
    public static function strongest(self ...$effects): self
    {
        $strongest = self::Read;

        foreach ($effects as $effect) {
            if ($effect->rank() > $strongest->rank()) {
                $strongest = $effect;
            }
        }

        return $strongest;
    }

    /** Get how strong it is: higher changes more. */
    public function rank(): int
    {
        return match ($this) {
            self::Read => 0,
            self::Write => 1,
            self::External => 2,
            self::Destructive => 3,
        };
    }
}
