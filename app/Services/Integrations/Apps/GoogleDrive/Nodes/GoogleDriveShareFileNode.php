<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleDrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'google_drive_share_file', category: 'google_drive')]
class GoogleDriveShareFileNode extends AbstractGoogleDriveNode
{
    public function name(): string
    {
        return 'Google Drive: Share File';
    }

    public function description(): string
    {
        return 'Gives a person, or anyone with the link, access to a file or folder.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['file_id', 'type', 'role'],
            'properties' => [
                ...$this->credentialFields(),
                'file_id' => Field::dynamic('File', 'google_drive.files', 'Pick a file or folder, or enter a Drive file ID.', '1AbCdEfGhIjKlMnOp'),
                'type' => Field::select('Share with', [
                    'user' => 'One person',
                    'anyone' => 'Anyone with the link',
                ], null, 'user'),
                'email' => Field::text('Email address', 'Needed when sharing with one person.', 'name@example.com'),
                'role' => Field::select('Access', [
                    'reader' => 'Can view',
                    'commenter' => 'Can comment',
                    'writer' => 'Can edit',
                ], null, 'reader'),
                'send_notification' => Field::boolean('Email them', 'Send the person Google\'s sharing email.', true),
                'message' => Field::textarea('Message', 'Added to the sharing email.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $type = Cast::string($config['type'] ?? 'user');
        $email = trim(Cast::string($config['email'] ?? ''));

        if ($type === 'user' && $email === '') {
            throw new InvalidArgumentException('Google Drive: enter the email address to share with.');
        }

        $query = http_build_query([
            'supportsAllDrives' => 'true',
            'sendNotificationEmail' => $type === 'user' && ($config['send_notification'] ?? true) ? 'true' : 'false',
            ...(trim(Cast::string($config['message'] ?? '')) !== '' ? ['emailMessage' => $config['message']] : []),
        ]);

        return $this->post($context, '/files/'.rawurlencode(Cast::string($config['file_id']))."/permissions?{$query}", $config, array_filter([
            'type' => $type,
            'role' => $config['role'] ?? 'reader',
            'emailAddress' => $type === 'user' ? $email : null,
        ]));
    }
}
