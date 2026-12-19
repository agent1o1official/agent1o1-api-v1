<?php

declare(strict_types=1);

namespace App\Rules\Artifacts;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** The files that can go with a chat message: work already in the workspace by id, or new files. */
final class MessageFiles
{
    public const string TYPES = 'mimes:jpg,jpeg,png,gif,webp,pdf,txt,csv,md,markdown,json,xml,yaml,yml,html,htm,docx,xlsx,xls,pptx,odt,ods';

    /**
     * Get their rules.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['uuid', 'distinct'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', self::TYPES, 'max:'.config()->integer('artifacts.max_upload_kilobytes')],
        ];
    }

    /**
     * Get the new files a request carries.
     *
     * @return list<UploadedFile>
     */
    public static function uploaded(FormRequest $request): array
    {
        $files = $request->file('files');

        return is_array($files) ? array_values($files) : [];
    }
}
