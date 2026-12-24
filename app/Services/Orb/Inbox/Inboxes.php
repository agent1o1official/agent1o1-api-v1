<?php

declare(strict_types=1);

namespace App\Services\Orb\Inbox;

use App\Contracts\Orb\Mailbox;
use App\Exceptions\Orb\InboxUnavailable;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Orb\Inbox;
use App\Models\Orb\InboxLabel;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Credentials\CredentialTokens;
use App\Services\Orb\Capabilities\AppCapabilities;
use Illuminate\Support\Str;

/**
 * A member's mailbox settings and labels, and the way into the mailbox itself.
 *
 * A label whose name is already in the mailbox is used rather than doubled,
 * and renaming one here renames it there, so mail already filed follows.
 */
final readonly class Inboxes
{
    public const array APPS = ['gmail', 'outlook'];

    /** @var list<array{key: string, name: string, definition: string, color: string, archives: bool}> */
    private const array STARTER = [
        ['key' => 'needs_reply', 'name' => 'Needs reply', 'definition' => 'The sender is waiting for a reply from me.', 'color' => '#ef4444', 'archives' => false],
        ['key' => 'time_sensitive', 'name' => 'Time sensitive', 'definition' => 'There is an explicit deadline, date or urgency.', 'color' => '#f59e0b', 'archives' => false],
        ['key' => 'waiting_on_you', 'name' => 'Waiting on you', 'definition' => 'Progress is blocked until I act: approve, review, sign or decide.', 'color' => '#8b5cf6', 'archives' => false],
        ['key' => 'fyi', 'name' => 'FYI', 'definition' => 'Useful for me to know, but no action is needed.', 'color' => '#3b82f6', 'archives' => false],
        ['key' => 'low_priority', 'name' => 'Low priority', 'definition' => 'Of little value right now: newsletters, promotions, automated notifications.', 'color' => '#6b7280', 'archives' => true],
    ];

    public function __construct(private AppCapabilities $apps, private CredentialTokens $tokens) {}

    /** Get the member's settings, made off, with the starter labels, on first look. */
    public function for(Workspace $workspace, User $user): Inbox
    {
        $inbox = Inbox::query()->firstOrCreate(['workspace_id' => $workspace->id, 'user_id' => $user->id]);

        if ($inbox->wasRecentlyCreated) {
            foreach (self::STARTER as $position => $label) {
                $inbox->labels()->create([...$label, 'position' => $position]);
            }
        }

        return $inbox;
    }

    /** Get the account of the app sorted: the one chosen, else the first connected. */
    public function account(Inbox $inbox): ?ConnectorCredential
    {
        return $this->apps->accountFor($inbox->workspace_id, $inbox->user_id, $inbox->app === null ? self::APPS : [$inbox->app], ownOnly: true);
    }

    /**
     * Open the mailbox.
     *
     * @throws InboxUnavailable
     */
    public function open(Inbox $inbox): Mailbox
    {
        $account = $this->account($inbox) ?? throw new InboxUnavailable('Connect your own Gmail or Outlook in Apps first.');
        $token = $this->tokens->accessToken($account);

        return $account->connector->key === 'outlook' ? new OutlookMailbox($token) : new GmailMailbox($token);
    }

    /** Make sure every label in use is in the mailbox. */
    public function syncLabels(Inbox $inbox, Mailbox $mailbox): void
    {
        $existing = $mailbox->labels();

        foreach ($inbox->labels()->where('enabled', true)->get() as $label) {
            if ($label->provider_label_id === null || ! in_array($label->provider_label_id, $existing, true)) {
                $label->update(['provider_label_id' => $existing[Str::lower($label->name)] ?? $mailbox->createLabel($label->name)]);
            }
        }
    }

    /** Rename a label here and in the mailbox. */
    public function rename(Inbox $inbox, InboxLabel $label, string $name): void
    {
        $id = $label->provider_label_id;

        if ($id !== null && $label->name !== $name) {
            $id = $this->open($inbox)->renameLabel($id, $name);
        }

        $label->update(['name' => $name, 'provider_label_id' => $id]);
    }
}
