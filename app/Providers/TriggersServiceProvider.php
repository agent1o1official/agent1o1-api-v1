<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Triggers\Push\ActiveCampaignIngress;
use App\Services\Triggers\Push\ActiveCampaignSource;
use App\Services\Triggers\Push\AirtableIngress;
use App\Services\Triggers\Push\AirtableSource;
use App\Services\Triggers\Push\AsanaIngress;
use App\Services\Triggers\Push\AsanaSource;
use App\Services\Triggers\Push\ClickUpIngress;
use App\Services\Triggers\Push\ClickUpSource;
use App\Services\Triggers\Push\DiscordIngress;
use App\Services\Triggers\Push\DiscordSource;
use App\Services\Triggers\Push\GitHubIngress;
use App\Services\Triggers\Push\GitHubSource;
use App\Services\Triggers\Push\GmailIngress;
use App\Services\Triggers\Push\GmailMessageSource;
use App\Services\Triggers\Push\GoogleCalendarSource;
use App\Services\Triggers\Push\GoogleChannelIngress;
use App\Services\Triggers\Push\GoogleDocsSource;
use App\Services\Triggers\Push\GoogleDriveSource;
use App\Services\Triggers\Push\GoogleFormsIngress;
use App\Services\Triggers\Push\GoogleFormsSource;
use App\Services\Triggers\Push\GoogleSheetsSource;
use App\Services\Triggers\Push\JiraIngress;
use App\Services\Triggers\Push\JiraSource;
use App\Services\Triggers\Push\KitIngress;
use App\Services\Triggers\Push\KitSource;
use App\Services\Triggers\Push\LinearIngress;
use App\Services\Triggers\Push\LinearSource;
use App\Services\Triggers\Push\MailchimpIngress;
use App\Services\Triggers\Push\MailchimpSource;
use App\Services\Triggers\Push\MailgunIngress;
use App\Services\Triggers\Push\MailgunSource;
use App\Services\Triggers\Push\MondayIngress;
use App\Services\Triggers\Push\MondaySource;
use App\Services\Triggers\Push\NotionIngress;
use App\Services\Triggers\Push\NotionSource;
use App\Services\Triggers\Push\OutlookIngress;
use App\Services\Triggers\Push\OutlookMessageSource;
use App\Services\Triggers\Push\PipedriveIngress;
use App\Services\Triggers\Push\PipedriveSource;
use App\Services\Triggers\Push\PostmarkIngress;
use App\Services\Triggers\Push\PostmarkSource;
use App\Services\Triggers\Push\PushSources;
use App\Services\Triggers\Push\ResendIngress;
use App\Services\Triggers\Push\ResendSource;
use App\Services\Triggers\Push\ShopifyIngress;
use App\Services\Triggers\Push\ShopifySource;
use App\Services\Triggers\Push\SlackIngress;
use App\Services\Triggers\Push\SlackMessageSource;
use App\Services\Triggers\Push\StripeIngress;
use App\Services\Triggers\Push\StripeSource;
use App\Services\Triggers\Push\TelegramIngress;
use App\Services\Triggers\Push\TelegramSource;
use App\Services\Triggers\Push\TrelloIngress;
use App\Services\Triggers\Push\TrelloSource;
use App\Services\Triggers\Push\TwilioIngress;
use App\Services\Triggers\Push\TwilioSource;
use App\Services\Triggers\Push\TypeformIngress;
use App\Services\Triggers\Push\TypeformSource;
use App\Services\Triggers\Push\YouTubeUploadsIngress;
use App\Services\Triggers\Push\YouTubeUploadsSource;
use App\Services\Triggers\Push\ZohoDeskIngress;
use App\Services\Triggers\Push\ZohoDeskSource;
use App\Services\Triggers\Push\ZohoIngress;
use App\Services\Triggers\Push\ZohoSource;
use Illuminate\Support\ServiceProvider;

/** Register the providers that push events to triggers, when the registry is first used. */
final class TriggersServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        $this->app->afterResolving(PushSources::class, function (PushSources $sources): void {
            $pairs = [
                [SlackMessageSource::class, SlackIngress::class],
                [GmailMessageSource::class, GmailIngress::class],
                [OutlookMessageSource::class, OutlookIngress::class],
                [GoogleDriveSource::class, new GoogleChannelIngress('google_drive')],
                [GoogleCalendarSource::class, new GoogleChannelIngress('google_calendar')],
                [GoogleSheetsSource::class, new GoogleChannelIngress('google_sheets')],
                [GoogleDocsSource::class, new GoogleChannelIngress('google_docs')],
                [GoogleFormsSource::class, GoogleFormsIngress::class],
                [YouTubeUploadsSource::class, YouTubeUploadsIngress::class],
                [GitHubSource::class, GitHubIngress::class],
                [NotionSource::class, NotionIngress::class],
                [LinearSource::class, LinearIngress::class],
                [JiraSource::class, JiraIngress::class],
                [TelegramSource::class, TelegramIngress::class],
                [DiscordSource::class, DiscordIngress::class],
                [TwilioSource::class, TwilioIngress::class],
                [TypeformSource::class, TypeformIngress::class],
                [MailchimpSource::class, MailchimpIngress::class],
                [KitSource::class, KitIngress::class],
                [ActiveCampaignSource::class, ActiveCampaignIngress::class],
                [ResendSource::class, ResendIngress::class],
                [PostmarkSource::class, PostmarkIngress::class],
                [MailgunSource::class, MailgunIngress::class],
                [TrelloSource::class, TrelloIngress::class],
                [AsanaSource::class, AsanaIngress::class],
                [ClickUpSource::class, ClickUpIngress::class],
                [AirtableSource::class, AirtableIngress::class],
                [MondaySource::class, MondayIngress::class],
                [PipedriveSource::class, PipedriveIngress::class],
                [ZohoSource::class, ZohoIngress::class],
                [ZohoDeskSource::class, ZohoDeskIngress::class],
                [StripeSource::class, StripeIngress::class],
                [ShopifySource::class, ShopifyIngress::class],
            ];

            foreach ($pairs as [$source, $ingress]) {
                $sources->register($this->app->make($source), is_string($ingress) ? $this->app->make($ingress) : $ingress);
            }
        });
    }
}
