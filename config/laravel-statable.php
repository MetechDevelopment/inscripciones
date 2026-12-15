<?php

declare(strict_types=1);

use Iben\Statable\Models\StateHistory;

return [
    // You can override that to provide custom model classes when needed
    // Your custom classes should extend the corresponding package model class
    'models' => [
        'state_history' => StateHistory::class,
    ],
];
