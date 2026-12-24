<?php

declare(strict_types=1);

namespace App\Ai\Tools\Orb;

use App\Enums\Orb\StyleKind;
use App\Enums\Orb\StyleSource;
use App\Models\Runtime\Session;
use App\Services\Orb\Style\StyleProfiles;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/** Save a lasting preference the member states about how Orb should answer ("keep it shorter", "always use tables"); they can see and undo every change in their styles. */
final readonly class UpdateStyleTool implements Tool
{
    public const string NAME = 'update_style';

    /** Create a new tool instance. */
    public function __construct(private Session $session) {}

    /** Get the tool's name. */
    public function name(): string
    {
        return self::NAME;
    }

    /** Get the description of the tool's purpose. */
    public function description(): string
    {
        return 'Saves a lasting preference about how you should answer the person. Use "tone" for how you write (length, formality, language, emoji) and "design" for how answers are laid out (bullets, tables, headings, summaries first). '
            .'Only for preferences they state about all future answers, not one-off requests. Pass the complete new notes: keep the existing ones (shown in your instructions) unless the person contradicts them, and add the new preference as a short bullet.';
    }

    /** Execute the tool. */
    public function handle(Request $request): string
    {
        $kind = StyleKind::tryFrom($request->string('kind')->toString());
        $notes = trim($request->string('notes')->toString());

        if (! $kind instanceof StyleKind) {
            return 'Unknown style. Use "tone" or "design".';
        }

        if ($this->session->user_id === null || $notes === '') {
            return 'There is nothing to save, or no member to save it for.';
        }

        $revision = resolve(StyleProfiles::class)->update($this->session->workspace_id, $this->session->user_id, $kind, $notes, StyleSource::Member, $request->filled('reason') ? $request->string('reason')->toString() : null);

        return "Saved their {$kind->value} preferences (version {$revision->version}).";
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(['tone', 'design'])->required(),
            'notes' => $schema->string()->required()->description('The complete notes for this style, as short bullets.'),
            'reason' => $schema->string()->description('What the person said that asked for it.'),
        ];
    }
}
