<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Model
    |--------------------------------------------------------------------------
    |
    | The model catalog entry Orb uses when the member hasn't picked a model.
    |
    */

    'model_catalog' => env('ORB_MODEL_CATALOG', 'personal-assistant'),

    /*
    |--------------------------------------------------------------------------
    | Provider Override
    |--------------------------------------------------------------------------
    |
    | A raw provider to run Orb on instead of the catalog entry. Leave it
    | empty to use the catalog.
    |
    */

    'provider' => env('ORB_PROVIDER', ''),

    /*
    |--------------------------------------------------------------------------
    | Model Override
    |--------------------------------------------------------------------------
    |
    | A raw model to run Orb on, used with the provider override.
    |
    */

    'model' => env('ORB_MODEL', ''),

    /*
    |--------------------------------------------------------------------------
    | Name
    |--------------------------------------------------------------------------
    |
    | Orb's public name. Code, tables and routes stay neutral, so a rename is
    | an environment change.
    |
    */

    'name' => env('ORB_NAME', 'Orb'),

    /*
    |--------------------------------------------------------------------------
    | Brand
    |--------------------------------------------------------------------------
    |
    | How Orb presents itself in the apps: tagline, description, colours,
    | icons and the names of its features.
    |
    */

    'brand' => [
        'tagline' => env('ORB_TAGLINE', 'Your personal AI agent'),
        'description' => env('ORB_DESCRIPTION', 'Reads your apps, preps your day and handles your inbox.'),
        'emoji' => env('ORB_EMOJI', '🔮'),
        'color' => env('ORB_COLOR', '#7C3AED'),
        'icon_url' => env('ORB_ICON_URL', '/brand/assistant/icon.svg'),
        'avatar_url' => env('ORB_AVATAR_URL', '/brand/assistant/avatar.png'),
        'feature_names' => [
            'brief' => env('ORB_BRIEF_NAME', 'Daily brief'),
            'meeting_prep' => env('ORB_MEETING_PREP_NAME', 'Meeting prep'),
            'inbox' => env('ORB_INBOX_NAME', 'Smart inbox'),
            'follow_ups' => env('ORB_FOLLOW_UPS_NAME', 'Follow-ups'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Voice
    |--------------------------------------------------------------------------
    |
    | Whether members may talk to Orb. Voice also needs a transcription
    | provider set in config/ai.php.
    |
    */

    'voice' => (bool) env('ORB_VOICE', true),

    /*
    |--------------------------------------------------------------------------
    | Quiet Reply
    |--------------------------------------------------------------------------
    |
    | The reply a quiet task gives when nothing needs the member. A reply that
    | is exactly this is never shown.
    |
    */

    'quiet_reply' => 'NOTHING_TO_REPORT',

    /*
    |--------------------------------------------------------------------------
    | Private Chats
    |--------------------------------------------------------------------------
    |
    | How many hours a private chat with Orb lasts before it is deleted.
    |
    */

    'private_chat_hours' => (int) env('ORB_PRIVATE_CHAT_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Decision Cards
    |--------------------------------------------------------------------------
    |
    | How long a decision card waits for the member before it expires.
    |
    */

    'decision_expires_minutes' => (int) env('ORB_DECISION_EXPIRES_MINUTES', 1440),

    /*
    |--------------------------------------------------------------------------
    | Rule Offers
    |--------------------------------------------------------------------------
    |
    | After this many Allow once decisions in a row on the same action to the
    | same place and people, the next card offers to always allow it. 0 turns
    | the offer off.
    |
    */

    'offer_rule_after' => (int) env('ORB_OFFER_RULE_AFTER', 3),

    /*
    |--------------------------------------------------------------------------
    | Safety Check
    |--------------------------------------------------------------------------
    |
    | Checks an important action against what the member asked for, in their
    | own words and rules, so text from a web page or an email can't answer a
    | decision card or set off an action.
    |
    */

    'safety_check' => (bool) env('ORB_SAFETY_CHECK', true),

    /*
    |--------------------------------------------------------------------------
    | Meeting Prep
    |--------------------------------------------------------------------------
    |
    | How many minutes before a meeting its prep starts, unless the task sets
    | its own.
    |
    */

    'meeting_prep_minutes' => (int) env('ORB_MEETING_PREP_MINUTES', 30),

    /*
    |--------------------------------------------------------------------------
    | Task Updates
    |--------------------------------------------------------------------------
    |
    | A check-in's update waits for a pause of this many minutes in the chat,
    | up to `max_announce_waits` times, before it is posted anyway. Other tasks
    | post theirs at once.
    |
    */

    'chat_pause_minutes' => (int) env('ORB_CHAT_PAUSE_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Inbox
    |--------------------------------------------------------------------------
    |
    | Labels below `min_confidence` are dropped, and each email gets at most
    | `labels_per_email` labels.
    |
    */

    'inbox' => [
        'min_confidence' => (float) env('ORB_INBOX_MIN_CONFIDENCE', 0.6),
        'labels_per_email' => (int) env('ORB_INBOX_LABELS_PER_EMAIL', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tasks
    |--------------------------------------------------------------------------
    |
    | How many tasks one member may have that run on a schedule or an event.
    |
    */

    'tasks' => [
        'max_scheduled_per_member' => (int) env('ORB_TASKS_MAX_SCHEDULED_PER_MEMBER', 50),
    ],

    /*
    |--------------------------------------------------------------------------
    | Follow-Ups
    |--------------------------------------------------------------------------
    |
    | How many email threads are watched for a reply at once, and the longest
    | wait, in days.
    |
    */

    'follow_ups' => [
        'max_waiting' => (int) env('ORB_FOLLOW_UPS_MAX_WAITING', 50),
        'max_days' => (int) env('ORB_FOLLOW_UPS_MAX_DAYS', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Announcement Waits
    |--------------------------------------------------------------------------
    |
    | How many times a check-in's update waits for a pause in the chat before it
    | is posted.
    |
    */

    'max_announce_waits' => (int) env('ORB_MAX_ANNOUNCE_WAITS', 6),

];
