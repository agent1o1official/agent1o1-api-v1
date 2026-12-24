<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_get_file', category: 'telegram')]
class TelegramGetFileNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Get File';
    }

    public function description(): string
    {
        return 'Looks up a file a person sent the bot (from a trigger\'s file_id) and, if asked, gives a link to download it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['file_id'],
            'properties' => [
                ...$this->credentialFields(),
                'file_id' => Field::text('File id', 'The file_id from a message trigger. Files over 20 MB can\'t be downloaded by bots.'),
                'include_download_url' => Field::boolean('Include a download link', 'The link has the bot\'s token in it, so use it in a following step and don\'t share or store it.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $file = (array) $this->call($context, $config, 'getFile', ['file_id' => $this->requiredString($config, 'file_id', 'The file id')]);
        $path = $file['file_path'] ?? null;

        return [
            'file_id' => $file['file_id'] ?? null,
            'file_unique_id' => $file['file_unique_id'] ?? null,
            'file_size' => $file['file_size'] ?? null,
            'file_path' => $path,
            'download_url' => $path !== null && filter_var($config['include_download_url'] ?? false, FILTER_VALIDATE_BOOLEAN)
                ? 'https://api.telegram.org/file/bot'.$this->accessToken($context, $config).'/'.Cast::string($path)
                : null,
        ];
    }
}
