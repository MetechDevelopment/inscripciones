<?php

declare(strict_types=1);

use App\Actions\AcceptCheckoutAction;
use App\Actions\CancelCheckoutAction;
use App\Actions\DenyCheckoutAction;
use App\Actions\HangCheckoutAction;
use App\Actions\InviteCheckoutAction;
use App\Actions\PayCheckoutAction;
use App\Actions\VerifyCheckoutAction;
use App\Models\Checkout;

return [
    'checkout' => [
        // class of your domain object
        'class' => Checkout::class,

        // name of the graph (default is "default")
        'graph' => 'checkout',

        // property of your object holding the actual state (default is "state")
        'property_path' => 'status',

        'metadata' => [
            'title' => 'Checkout',
        ],

        // list of all possible states
        'states' => [
            'new',
            'accepted',
            'processing',
            'paid',
            'pending',
            'denied',
            'cancelled',
            'disabled',
            'verified',
        ],

        // list of all possible transitions
        'transitions' => [
            'accept' => [
                'from' => ['new', 'denied'],
                'to' => 'accepted',
            ],
            'invite' => [
                'from' => ['new', 'denied', 'accepted', 'pending'],
                'to' => 'paid',
            ],
            'process' => [
                'from' => ['accepted'],
                'to' => 'processing',
            ],
            'pay' => [
                'from' => ['processing', 'pending', 'new', 'denied', 'paid'],
                'to' => 'paid',
            ],
            'hang' => [
                'from' => ['processing'],
                'to' => 'pending',
            ],
            'disable' => [
                'from' => ['processing'],
                'to' => 'disabled',
            ],
            'deny' => [
                'from' => ['new'],
                'to' => 'denied',
            ],
            'cancel' => [
                'from' => ['new', 'accepted', 'paid', 'pending', 'processing'],
                'to' => 'cancelled',
            ],
            'verify' => [
                'from' => ['paid', 'pending'],
                'to' => 'verified',
            ],
        ],

        // list of all callbacks
        'callbacks' => [
            // will be called before applying a transition
            'before' => [
                'before_accept' => [
                    'on' => 'accept',
                    'do' => [AcceptCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
                'before_cancel' => [
                    'on' => 'cancel',
                    'do' => [CancelCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
                'before_deny' => [
                    'on' => 'deny',
                    'do' => [DenyCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
                'before_invite' => [
                    'on' => 'invite',
                    'do' => [InviteCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
                'before_pay' => [
                    'on' => 'pay',
                    'do' => [PayCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
                'before_hang' => [
                    'on' => 'hang',
                    'do' => [HangCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
                'before_verify' => [
                    'on' => 'verify',
                    'do' => [VerifyCheckoutAction::class, 'before'],
                    'args' => ['object', 'event'],
                ],
            ],

            // will be called after applying a transition
            'after' => [
                'after_accept' => [
                    'on' => 'accept',
                    'do' => [AcceptCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'after_cancel' => [
                    'on' => 'cancel',
                    'do' => [CancelCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'after_deny' => [
                    'on' => 'deny',
                    'do' => [DenyCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'after_invite' => [
                    'on' => 'invite',
                    'do' => [InviteCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'after_pay' => [
                    'on' => 'pay',
                    'do' => [PayCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'after_hang' => [
                    'on' => 'hang',
                    'do' => [HangCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'after_verify' => [
                    'on' => 'verify',
                    'do' => [VerifyCheckoutAction::class, 'after'],
                    'args' => ['object', 'event'],
                ],
                'history' => [
                    'do' => 'StateHistoryManager@storeHistory',
                ],
            ],
        ],
    ],
];
