<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stellum_bridge' => [
        'url'                      => env('STELLUM_BRIDGE_URL', ''),
        'token'                    => env('STELLUM_BRIDGE_TOKEN', ''),
        'pdf_cache_dir'            => env('PDF_CACHE_DIR', storage_path('app/pdf-cache')),
        'pdf_cache_max_mb'            => (int) env('PDF_CACHE_MAX_MB', 20480),
        'pdf_cache_min_free_disk_mb'  => max(2048, (int) env('PDF_CACHE_MIN_FREE_DISK_MB', 15360)),
        'pdf_cache_ttl_h'             => (int) env('PDF_CACHE_TTL_HOURS', 12),
        'pdf_cache_completed_ttl_min' => max(1, (int) env('PDF_CACHE_COMPLETED_TTL_MIN', 10)),
        'pdf_cache_xaccel'         => (bool) env('PDF_CACHE_XACCEL', false),
        'pdf_prefetch_buf'         => (int) env('PDF_PREFETCH_BUFFER', 60),
        'pdf_cache_max_concurrent' => max(1, (int) env('PDF_CACHE_MAX_CONCURRENT', 2)),
        'pdf_download_timeout'     => max(30, (int) env('PDF_DOWNLOAD_TIMEOUT', 240)),
        'pdf_low_speed_limit'      => max(1024, (int) env('PDF_LOW_SPEED_LIMIT', 10240)),
        'pdf_low_speed_time'       => max(15, (int) env('PDF_LOW_SPEED_TIME', 45)),
        'pdf_multipart_chunks'     => max(1, min(12, (int) env('PDF_MULTIPART_CHUNKS', 4))),
        'pdf_multipart_min_mb'     => max(1, (int) env('PDF_MULTIPART_MIN_MB', 4)),
        'indice_local_activo'      => (bool) env('INDICE_LOCAL_ACTIVO', false),
    ],

    'biometrico' => [
        'token'              => env('BIOMETRICO_API_TOKEN', ''),
        'antirebote_minutos' => (int) env('BIOMETRICO_ANTIREBOTE_MINUTOS', 5),
        'tolerancia_default' => (int) env('BIOMETRICO_TOLERANCIA_MINUTOS', 10),
    ],

];
