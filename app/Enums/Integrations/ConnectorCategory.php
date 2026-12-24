<?php

declare(strict_types=1);

namespace App\Enums\Integrations;

/** A group of apps in the catalogue. */
enum ConnectorCategory: string
{
    case Communication = 'communication';
    case Productivity = 'productivity';
    case Storage = 'storage';
    case Developer = 'developer';
    case Marketing = 'marketing';
    case Other = 'other';

    /** Get the label people see. */
    public function label(): string
    {
        return match ($this) {
            self::Communication => 'Communication',
            self::Productivity => 'Productivity',
            self::Storage => 'Files & Storage',
            self::Developer => 'Developer',
            self::Marketing => 'Marketing',
            self::Other => 'Other',
        };
    }

    /** Get the icon it is shown with. */
    public function icon(): string
    {
        return match ($this) {
            self::Communication => 'message',
            self::Productivity => 'briefcase',
            self::Storage => 'folder',
            self::Developer => 'code',
            self::Marketing => 'megaphone',
            self::Other => 'grid',
        };
    }
}
