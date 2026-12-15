<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send any email
    | messages sent by your application. Alternative mailers may be setup
    | and used as needed; however, this mailer will be used by default.
    |
    */

    'default' => env('MAIL_MAILER', 'smtp'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers to be used while
    | sending an e-mail. You will specify which one you are using for your
    | mailers below. You are free to add additional mailers as required.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses",
    |            "postmark", "log", "array"
    |
    */

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'host' => env('MAIL_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PORT', 587),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS'),
                'name' => env('MAIL_FROM_NAME'),
            ],
        ],
        'smtp_eventos' => [
            'transport' => 'smtp',
            'host' => env('MAIL_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PORT', 587),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS'),
                'name' => env('MAIL_FROM_NAME'),
            ],
        ],
        'smtp_green' => [
            'transport' => 'smtp',
            'host' => env('MAIL_GREEN_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_GREEN_PORT', 587),
            'encryption' => env('MAIL_GREEN_ENCRYPTION', 'tls'),
            'username' => env('MAIL_GREEN_USERNAME'),
            'password' => env('MAIL_GREEN_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_GREEN_FROM_ADDRESS'),
                'name' => env('MAIL_GREEN_FROM_NAME'),
            ],
        ],
        'smtp_telva' => [
            'transport' => 'smtp',
            'host' => env('MAIL_TELVA_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_TELVA_PORT', 587),
            'encryption' => env('MAIL_TELVA_ENCRYPTION', 'tls'),
            'username' => env('MAIL_TELVA_USERNAME'),
            'password' => env('MAIL_TELVA_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_TELVA_FROM_ADDRESS'),
                'name' => env('MAIL_TELVA_FROM_NAME'),
            ],
        ],

        'smtp_foro' => [
            'transport' => 'smtp',
            'host' => env('MAIL_FORO_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_FORO_PORT', 587),
            'encryption' => env('MAIL_FORO_ENCRYPTION', 'tls'),
            'username' => env('MAIL_FORO_USERNAME'),
            'password' => env('MAIL_FORO_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_FORO_FROM_ADDRESS'),
                'name' => env('MAIL_FORO_FROM_NAME'),
            ],
        ],

        'smtp_prjur' => [
            'transport' => 'smtp',
            'host' => env('MAIL_PRJUR_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PRJUR_PORT', 587),
            'encryption' => env('MAIL_PRJUR_ENCRYPTION', 'tls'),
            'username' => env('MAIL_PRJUR_USERNAME'),
            'password' => env('MAIL_PRJUR_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_PRJUR_FROM_ADDRESS'),
                'name' => env('MAIL_PRJUR_FROM_NAME'),
            ],
        ],

        'smtp_prfnd' => [
            'transport' => 'smtp',
            'host' => env('MAIL_PRFND_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PRFND_PORT', 587),
            'encryption' => env('MAIL_PRFND_ENCRYPTION', 'tls'),
            'username' => env('MAIL_PRFND_USERNAME'),
            'password' => env('MAIL_PRFND_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_PRFND_FROM_ADDRESS'),
                'name' => env('MAIL_PRFND_FROM_NAME'),
            ],
        ],

        'smtp_cf' => [
            'transport' => 'smtp',
            'host' => env('MAIL_CF_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_CF_PORT', 587),
            'encryption' => env('MAIL_CF_ENCRYPTION', 'tls'),
            'username' => env('MAIL_CF_USERNAME'),
            'password' => env('MAIL_CF_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_CF_FROM_ADDRESS'),
                'name' => env('MAIL_CF_FROM_NAME'),
            ],
        ],

        'smtp_marca' => [
            'transport' => 'smtp',
            'host' => env('MAIL_MARCA_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_MARCA_PORT', 587),
            'encryption' => env('MAIL_MARCA_ENCRYPTION', 'tls'),
            'username' => env('MAIL_MARCA_USERNAME'),
            'password' => env('MAIL_MARCA_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_MARCA_FROM_ADDRESS'),
                'name' => env('MAIL_MARCA_FROM_NAME'),
            ],
        ],

        'smtp_elmundo' => [
            'transport' => 'smtp',
            'host' => env('MAIL_ELMUNDO_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_ELMUNDO_PORT', 587),
            'encryption' => env('MAIL_ELMUNDO_ENCRYPTION', 'tls'),
            'username' => env('MAIL_ELMUNDO_USERNAME'),
            'password' => env('MAIL_ELMUNDO_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_ELMUNDO_FROM_ADDRESS'),
                'name' => env('MAIL_ELMUNDO_FROM_NAME'),
            ],
        ],

        'smtp_dm' => [
            'transport' => 'smtp',
            'host' => env('MAIL_DM_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_DM_PORT', 587),
            'encryption' => env('MAIL_DM_ENCRYPTION', 'tls'),
            'username' => env('MAIL_DM_USERNAME'),
            'password' => env('MAIL_DM_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_DM_FROM_ADDRESS'),
                'name' => env('MAIL_DM_FROM_NAME'),
            ],
        ],

        'smtp_ae' => [
            'transport' => 'smtp',
            'host' => env('MAIL_AE_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_AE_PORT', 587),
            'encryption' => env('MAIL_AE_ENCRYPTION', 'tls'),
            'username' => env('MAIL_AE_USERNAME'),
            'password' => env('MAIL_AE_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_AE_FROM_ADDRESS'),
                'name' => env('MAIL_AE_FROM_NAME'),
            ],
        ],

        'smtp_gmp' => [
            'transport' => 'smtp',
            'host' => env('MAIL_GMP_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_GMP_PORT', 587),
            'encryption' => env('MAIL_GMP_ENCRYPTION', 'tls'),
            'username' => env('MAIL_GMP_USERNAME'),
            'password' => env('MAIL_GMP_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_GMP_FROM_ADDRESS'),
                'name' => env('MAIL_GMP_FROM_NAME'),
            ],
        ],

        'smtp_tedae' => [
            'transport' => 'smtp',
            'host' => env('MAIL_TEDAE_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_TEDAE_PORT', 587),
            'encryption' => env('MAIL_TEDAE_ENCRYPTION', 'tls'),
            'username' => env('MAIL_TEDAE_USERNAME'),
            'password' => env('MAIL_TEDAE_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_TEDAE_FROM_ADDRESS'),
                'name' => env('MAIL_TEDAE_FROM_NAME'),
            ],
        ],

        'smtp_pci' => [
            'transport' => 'smtp',
            'host' => env('MAIL_PCI_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_PCI_PORT', 587),
            'encryption' => env('MAIL_PCI_ENCRYPTION', 'tls'),
            'username' => env('MAIL_PCI_USERNAME'),
            'password' => env('MAIL_PCI_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_PCI_FROM_ADDRESS'),
                'name' => env('MAIL_PCI_FROM_NAME'),
            ],
        ],

        'smtp_amaef' => [
            'transport' => 'smtp',
            'host' => env('MAIL_AMAEF_HOST', 'smtp.mailgun.org'),
            'port' => env('MAIL_AMAEF_PORT', 587),
            'encryption' => env('MAIL_AMAEF_ENCRYPTION', 'tls'),
            'username' => env('MAIL_AMAEF_USERNAME'),
            'password' => env('MAIL_AMAEF_PASSWORD'),
            'timeout' => null,
            'auth_mode' => null,
            'from' => [
                'address' => env('MAIL_AMAEF_FROM_ADDRESS'),
                'name' => env('MAIL_AMAEF_FROM_NAME'),
            ],
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'mailgun' => [
            'transport' => 'mailgun',
        ],

        'postmark' => [
            'transport' => 'postmark',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => '/usr/sbin/sendmail -bs',
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all e-mails sent by your application to be sent from
    | the same address. Here, you may specify a name and address that is
    | used globally for all e-mails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Markdown Mail Settings
    |--------------------------------------------------------------------------
    |
    | If you are using Markdown based email rendering, you may configure your
    | theme and component paths here, allowing you to customize the design
    | of the emails. Or, you may simply stick with the Laravel defaults!
    |
    */

    'markdown' => [
        'theme' => 'default',

        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

];
