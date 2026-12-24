<?php

declare(strict_types=1);

namespace App\Services\Channels\Teams;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * The Teams app package an admin uploads to add the platform's bot: manifest.json and its two icons.
 *
 * Upload it in the Teams admin center (Teams apps, Manage apps, Upload), or
 * with "Upload a custom app" in Teams itself; then a member connects their
 * workspace by sending the bot its connect code.
 */
final readonly class TeamsAppPackage
{
    public const string MANIFEST_VERSION = '1.17';

    /**
     * Get the manifest.
     *
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        $appId = config()->string('channels.teams.app_id');
        $name = Str::limit(config()->string('channels.teams.app_name'), 30, '');
        $website = rtrim(config()->string('app.frontend_url'), '/');

        return [
            '$schema' => 'https://developer.microsoft.com/en-us/json-schemas/teams/v'.self::MANIFEST_VERSION.'/MicrosoftTeams.schema.json',
            'manifestVersion' => self::MANIFEST_VERSION,
            'version' => '1.0.0',
            'id' => $appId,
            'developer' => ['name' => $name, 'websiteUrl' => $website, 'privacyUrl' => "{$website}/privacy", 'termsOfUseUrl' => "{$website}/terms"],
            'name' => ['short' => $name, 'full' => "{$name} for Teams"],
            'description' => [
                'short' => 'Talk to your AI assistant and agents from Teams.',
                'full' => "Mention {$name} in a channel or chat with it directly. Replies come back in the thread, and actions wait for approval.",
            ],
            'icons' => ['color' => 'color.png', 'outline' => 'outline.png'],
            'accentColor' => config()->string('channels.teams.accent_color'),
            'bots' => [['botId' => $appId, 'scopes' => ['personal', 'team', 'groupChat'], 'supportsFiles' => false, 'isNotificationOnly' => false]],
            'permissions' => ['identity', 'messageTeamMembers'],
            'validDomains' => array_filter([parse_url($website, PHP_URL_HOST)], is_string(...)),
        ];
    }

    /**
     * Build the package, getting the zip's bytes.
     *
     * @throws RuntimeException
     */
    public function zip(): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'teams-app-'.bin2hex(random_bytes(16)).'.zip';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not build the Teams app package.');
        }

        try {
            $zip->addFromString('manifest.json', json_encode($this->manifest(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $zip->addFile(resource_path('images/teams/color.png'), 'color.png');
            $zip->addFile(resource_path('images/teams/outline.png'), 'outline.png');
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            if (is_file($path)) {
                File::delete($path);
            }
        }
    }
}
