<?php

declare(strict_types=1);

namespace App\Contracts\Runtime;

/** A tool that asks the person something: it waits like an approval, and their answers come back as its result. */
interface AsksPerson extends ActsWithEffect
{
    /**
     * Put the person's answers into words for the model.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $answers
     */
    public function answered(array $arguments, array $answers): string;
}
