<?php

declare(strict_types=1);

use App\Models\InternalOneTimePassword;
use App\Services\ConsumeInternalOneTimePassword;
use App\Services\CreateInternalOneTimePassword;

return [
    'model' => InternalOneTimePassword::class,
    'actions' => [
        'create_one_time_password' => CreateInternalOneTimePassword::class,
        'consume_one_time_password' => ConsumeInternalOneTimePassword::class,
    ],
];
