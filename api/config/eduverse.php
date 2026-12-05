<?php

return [
    'seed_demo' => (bool) env('EDUVERSE_SEED_DEMO', false),
    'demo_password' => env('EDUVERSE_DEMO_PASSWORD', 'password'),

    'platform' => [
        'name' => env('APP_NAME', 'EDUVERSE'),
        'domain' => env('EDUVERSE_PLATFORM_DOMAIN', 'eduverse.test'),
        'commission_rate' => (float) env('EDUVERSE_PLATFORM_COMMISSION', 10),
        'currency' => env('EDUVERSE_DEFAULT_CURRENCY', 'EGP'),
    ],

    'payments' => [
        'default' => env('EDUVERSE_PAYMENT_PROVIDER', 'fake'),
        'providers' => [
            'fake' => [
                'class' => App\Services\Payments\FakeGateway::class,
                'label' => 'Sandbox (development only)',
            ],
            'paymob' => [
                'class' => App\Services\Payments\PaymobGateway::class,
                'api_key' => env('PAYMOB_API_KEY'),
                'integration_id' => env('PAYMOB_INTEGRATION_ID'),
                'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
                'iframe_id' => env('PAYMOB_IFRAME_ID'),
            ],
            'fawry' => [
                'class' => App\Services\Payments\FawryGateway::class,
                'merchant_code' => env('FAWRY_MERCHANT_CODE'),
                'security_key' => env('FAWRY_SECURITY_KEY'),
            ],
        ],
    ],

    'video' => [
        'default' => env('EDUVERSE_VIDEO_PROVIDER', 'fake'),
        'providers' => [
            'fake' => ['class' => App\Services\Video\FakeVideoProvider::class],
            'bunny' => [
                'class' => App\Services\Video\BunnyStreamProvider::class,
                'library_id' => env('BUNNY_STREAM_LIBRARY_ID'),
                'api_key' => env('BUNNY_STREAM_API_KEY'),
                'token_key' => env('BUNNY_STREAM_TOKEN_KEY'),
                'cdn_host' => env('BUNNY_STREAM_CDN_HOST'),
            ],
            'mux' => [
                'class' => App\Services\Video\MuxProvider::class,
                'token_id' => env('MUX_TOKEN_ID'),
                'token_secret' => env('MUX_TOKEN_SECRET'),
            ],
        ],
    ],

    'ai' => [
        'default' => env('EDUVERSE_AI_PROVIDER', 'fake'),
        'providers' => [
            'fake' => ['class' => App\Services\Ai\ExtractiveProvider::class],
            'openai' => [
                'class' => App\Services\Ai\OpenAiProvider::class,
                'api_key' => env('OPENAI_API_KEY'),
                'model' => env('EDUVERSE_AI_MODEL', 'gpt-4o-mini'),
                'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            ],
        ],
        'max_context_chunks' => 5,
    ],

    'meetings' => [
        'livekit' => [
            'url' => env('LIVEKIT_URL'),
            'api_key' => env('LIVEKIT_API_KEY'),
            'api_secret' => env('LIVEKIT_API_SECRET'),
        ],
        'zoom' => ['account_id' => env('ZOOM_ACCOUNT_ID'), 'client_id' => env('ZOOM_CLIENT_ID'), 'client_secret' => env('ZOOM_CLIENT_SECRET')],
        'google_meet' => ['credentials_path' => env('GOOGLE_MEET_CREDENTIALS_PATH')],
    ],

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'storage' => [
        'disk' => env('EDUVERSE_STORAGE_DISK', 'local'),
        'max_upload_mb' => (int) env('EDUVERSE_MAX_UPLOAD_MB', 25),
        'allowed_mimes' => [
            'image/*', 'application/pdf', 'text/plain', 'text/csv',
            'application/zip', 'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'audio/*', 'video/*',
        ],
    ],

    'mail' => [
        'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@eduverse.test'),
        'from_name' => env('MAIL_FROM_NAME', 'EDUVERSE'),
        'queue_announcements' => (bool) env('EDUVERSE_MAIL_QUEUE_ANNOUNCEMENTS', true),
    ],

    'pdf' => [
        'company' => env('EDUVERSE_PDF_COMPANY', 'EDUVERSE'),
        'support_email' => env('EDUVERSE_PDF_SUPPORT_EMAIL', 'support@eduverse.test'),
        'footer' => env('EDUVERSE_PDF_FOOTER', 'EDUVERSE - platform'),
    ],

    'messaging' => [
        'sms' => [
            'driver' => env('EDUVERSE_SMS_DRIVER', 'log'),
            'from' => env('EDUVERSE_SMS_FROM'),
            'twilio' => [
                'sid' => env('TWILIO_ACCOUNT_SID'),
                'token' => env('TWILIO_AUTH_TOKEN'),
                'from' => env('TWILIO_FROM_NUMBER'),
            ],
        ],
        'whatsapp' => [
            'driver' => env('EDUVERSE_WHATSAPP_DRIVER', 'log'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'token' => env('WHATSAPP_TOKEN'),
            'api_version' => env('WHATSAPP_API_VERSION', 'v20.0'),
        ],
    ],

    'security' => [
        'login_throttle' => (int) env('LOGIN_THROTTLE', 10),
        'two_factor_issuer' => env('EDUVERSE_TWO_FACTOR_ISSUER', 'EDUVERSE'),
        'two_factor_window' => 1,
        'domain_txt_prefix' => env('EDUVERSE_DOMAIN_TXT_PREFIX', '_eduverse'),
    ],

    'limits' => [
        'defaults' => [
            'students' => 0,
            'courses' => 0,
            'staff' => 0,
            'storage_mb' => 0,
            'video_minutes' => 0,
            'ai_tokens' => 0,
        ],
    ],
];
