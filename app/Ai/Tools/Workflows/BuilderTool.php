<?php

declare(strict_types=1);

namespace App\Ai\Tools\Workflows;

use App\Exceptions\Workflows\BuilderConflict;
use App\Models\Auth\User;
use App\Models\Workflows\WorkflowBuilderSession;
use Closure;
use InvalidArgumentException;
use JsonException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Throwable;

/**
 * A builder agent tool over one session's draft.
 *
 * Its arguments come from a model, so each is read defensively, and any
 * problem goes back to the model as the tool's result for it to correct,
 * never as an exception that would fail the turn.
 */
abstract class BuilderTool implements Tool
{
    public function __construct(
        protected readonly WorkflowBuilderSession $session,
        protected readonly ?User $actingUser = null,
    ) {}

    /** Get the tool's name. */
    abstract public function name(): string;

    /**
     * Run the tool's work, answering a bad argument with its message and anything unexpected with a generic one.
     *
     * @param  Closure(): string  $answer
     */
    protected function answer(Closure $answer): string
    {
        try {
            return $answer();
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);

            return "{$this->name()} failed unexpectedly, so nothing was changed. Check the arguments and try again.";
        }
    }

    /**
     * Make an edit, telling the model to reread the draft when the member changed it meanwhile.
     *
     * @param  Closure(): string  $edit
     */
    protected function attemptEdit(Closure $edit): string
    {
        return $this->answer(function () use ($edit): string {
            try {
                return $edit();
            } catch (BuilderConflict) {
                $this->session->refresh();

                return $this->session->status->isEditable()
                    ? 'The user changed the draft while you were working, so this edit was not applied. Call read_draft to see the current draft, then try again.'
                    : BuilderConflict::archived()->getMessage().' Stop editing and tell the user.';
            }
        });
    }

    /** Get who the edits are credited to: the member who sent the message, else the session's owner. */
    protected function editor(): User
    {
        return $this->actingUser ?? $this->session->user;
    }

    /** Read a required text argument. */
    protected function stringArgument(Request $request, string $name): string
    {
        return $this->optionalStringArgument($request, $name) ?? throw new InvalidArgumentException("The {$name} argument is required.");
    }

    /** Read an optional text argument. */
    protected function optionalStringArgument(Request $request, string $name): ?string
    {
        $value = $request->all()[$name] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            throw new InvalidArgumentException("The {$name} argument must be a string.");
        }

        return (string) $value;
    }

    /**
     * Read a JSON-object argument, sent as a JSON string or as the object itself.
     *
     * @return array<string, mixed>
     */
    protected function objectArgument(Request $request, string $name): array
    {
        $value = $request->all()[$name] ?? null;

        if (is_string($value)) {
            if (trim($value) === '') {
                return [];
            }

            try {
                $value = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException("{$name} must be a valid JSON object string.");
            }
        }

        if ($value === null || $value === []) {
            return [];
        }

        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException("{$name} must be a JSON object, like {\"field\": \"value\"}.");
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * Read a list of strings, sent as a list, a JSON list or one string.
     *
     * @return list<string>
     */
    protected function stringListArgument(Request $request, string $name): array
    {
        $value = $request->all()[$name] ?? null;

        if (is_string($value) && str_starts_with(trim($value), '[')) {
            try {
                $value = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException("{$name} must be a list of strings.");
            }
        }

        if ($value === null || $value === '') {
            return [];
        }

        $values = [];

        foreach (is_array($value) ? $value : [$value] as $item) {
            if (! is_string($item) || $item === '') {
                throw new InvalidArgumentException("{$name} must be a list of strings.");
            }

            $values[] = $item;
        }

        return array_values(array_unique($values));
    }

    /**
     * Encode a result for the model.
     *
     * @param  array<mixed>  $value
     */
    protected function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
