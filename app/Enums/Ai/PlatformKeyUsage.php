<?php

declare(strict_types=1);

namespace App\Enums\Ai;

/**
 * When a workspace's AI calls may use the platform's own keys, paid in credits.
 *
 * Fallback: whenever the workspace's key can't serve. WhenNoKey: only for providers it has no key for. Never: its own keys only.
 */
enum PlatformKeyUsage: string
{
    case Fallback = 'fallback';
    case WhenNoKey = 'when_no_key';
    case Never = 'never';
}
