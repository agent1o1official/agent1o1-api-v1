<?php

declare(strict_types=1);

namespace App\Enums\Artifacts;

/** What a piece of finished work is, as Orbit groups it. */
enum ArtifactKind: string
{
    case Brief = 'brief';
    case Document = 'document';
    case Deck = 'deck';
    case Sheet = 'sheet';
    case Image = 'image';
    case Dashboard = 'dashboard';
    case Site = 'site';
    case Data = 'data';
    case File = 'file';

    /** Guess the kind from a file's type. */
    public static function fromMimeType(string $mimeType): self
    {
        return match (true) {
            str_starts_with($mimeType, 'image/') => self::Image,
            $mimeType === 'text/html' => self::Site,
            in_array($mimeType, ['text/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], true) => self::Sheet,
            in_array($mimeType, ['application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'], true) => self::Deck,
            in_array($mimeType, ['application/json', 'application/xml', 'text/xml', 'text/yaml', 'application/yaml'], true) => self::Data,
            in_array($mimeType, ['application/pdf', 'text/plain', 'text/markdown', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], true) => self::Document,
            default => self::File,
        };
    }
}
