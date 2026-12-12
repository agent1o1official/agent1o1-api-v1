<?php

declare(strict_types=1);

use App\Models\Auth\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn (User $user, string $id): bool => (string) $user->id === $id);
