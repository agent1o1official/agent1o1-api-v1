<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

/*
|--------------------------------------------------------------------------
| How code is written (PLAN.md, sections 4 and 10)
|--------------------------------------------------------------------------
*/

arch('actions do one operation each')
    ->expect('App\Actions')
    ->classes()
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('actions never touch the http request')
    ->expect('App\Actions')
    ->not->toUse(['Illuminate\Http', Request::class, 'request', 'response']);

arch('data objects are final and readonly')
    ->expect('App\Data')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('enums are enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('contracts are interfaces')
    ->expect('App\Contracts')
    ->toBeInterfaces();

arch('controllers, jobs and tools leave queries to actions')
    ->expect(['App\Http\Controllers', 'App\Jobs', 'App\Mcp\Tools', 'App\Ai\Tools'])
    ->not->toUse(DB::class);

arch('models use uuidv7 keys')
    ->expect('App\Models')
    ->classes()
    ->toExtend(Model::class)
    ->toUseTrait(HasUuids::class);
