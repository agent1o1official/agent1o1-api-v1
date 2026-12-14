<?php

declare(strict_types=1);

namespace App\Enums\Auth;

/** How a member says they found the product, asked once in the app. */
enum DiscoverySource: string
{
    case GoogleSearch = 'google_search';
    case AiSearch = 'ai_search';
    case YouTube = 'youtube';
    case XTwitter = 'x_twitter';
    case LinkedIn = 'linkedin';
    case TikTokInstagram = 'tiktok_instagram';
    case Community = 'community';
    case Referral = 'referral';
    case Newsletter = 'newsletter';
    case Podcast = 'podcast';
    case Other = 'other';
}
