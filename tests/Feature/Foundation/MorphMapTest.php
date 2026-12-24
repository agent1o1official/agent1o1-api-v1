<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('lists every model in the morph map', function (): void {
    $models = collect(File::allFiles(app_path('Models')))
        ->map(fn (SplFileInfo $file): string => 'App\\Models\\'.Str::of($file->getRelativePathname())->beforeLast('.php')->replace('/', '\\'))
        ->values()
        ->all();

    expect($models)->not->toBeEmpty()
        ->and(array_diff($models, array_values(Relation::morphMap())))->toBe([]);
});
