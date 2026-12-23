<?php

// Limits and processing defaults for WebImage. Batch limits depend on the account type;
// hourly limits: guests 20 images/h, accounts 50 images/h, no hourly limit with a Tayon connection.
return [
    'limits' => [
        'guest' => [
            'max_files' => (int) env('WI_GUEST_MAX_FILES', 10),
            'max_mb' => (int) env('WI_GUEST_MAX_MB', 15),
            'per_hour' => (int) env('WI_GUEST_PER_HOUR', 20),
            'retention_minutes' => (int) env('WI_GUEST_RETENTION', 60),
        ],
        'user' => [
            'max_files' => (int) env('WI_USER_MAX_FILES', 50),
            'max_mb' => (int) env('WI_USER_MAX_MB', 25),
            'per_hour' => (int) env('WI_USER_PER_HOUR', 50),
            'retention_minutes' => (int) env('WI_USER_RETENTION', 1440),
        ],
        // a connected Tayon account (saved connection, or a verified token in the session)
        'tayon_per_hour' => null,
    ],

    // source images: anything bigger is refused before decoding (decompression bombs)
    'max_side' => 12000,
    'max_pixels' => 50_000_000,
    'max_output_side' => 8000,
    'max_overlays' => 5,
    'max_sizes' => 6,

    // Imagick resource limits per process (bytes)
    'imagick_memory' => 256 * 1024 * 1024,
    'imagick_map' => 512 * 1024 * 1024,

    // bot heuristics: seconds a person needs at least to fill a form (honeypot + this + Turnstile)
    'min_form_seconds' => (int) env('WI_MIN_FORM_SECONDS', 2),
    // email validation: look up MX records (off in tests)
    'email_mx_check' => (bool) env('WI_EMAIL_MX_CHECK', true),

    'queue' => env('WI_QUEUE', 'images'),
    'work_dir' => 'work', // under storage/app/private
];
