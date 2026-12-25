<?php

return [
    'default' => env('MULTISMS_DEFAULT_PROVIDER', 'kavenegar'),

    'providers' => [
        'kavenegar' => [
            'class' => \Usermp\MultiSms\Providers\KavehnegarProvider::class,
            'config' => [
                'api_key'    => env('KAVENEGAR_API_KEY'),
                'secret_key' => env('KAVENEGAR_SECRET_KEY'),
                'template_Id'=> env('KAVENEGAR_TEMPLATE_ID'),
            ]
        ],
        'farazsms' => [
            'class' => \Usermp\MultiSms\Providers\FarazSmsProvider::class,
            'config' => [
                'api_key'       => env('FARAZSMS_API_KEY'),
                'sender'        => env('FARAZSMS_SENDER'),
                'line_number'   => env('FARAZSMS_LINE_NUMBER'),
                'pattern_code'  => env('FARAZSMS_PATTERN_CODE'),
                'number_format' => env('FARAZSMS_NUMBER_FORMAT', 'english'),
            ]
        ]
    ]
];
