<?php

declare(strict_types=1);

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Welcome Page
|--------------------------------------------------------------------------
|
| The API has no web pages of its own; the root shows Laravel's welcome
| view.
|
*/

Route::get('/', fn (): Factory|View => view('welcome'));
