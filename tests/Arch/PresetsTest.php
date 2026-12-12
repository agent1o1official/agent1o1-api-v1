<?php

declare(strict_types=1);

arch('php')->preset()->php();

arch('security')->preset()->security();

arch('laravel')->preset()->laravel();

arch('strict types')
    ->expect('App')
    ->toUseStrictTypes();
