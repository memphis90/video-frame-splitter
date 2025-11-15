<?php


return [
    'video' => [
        'duration' => [
            'free' => env('MAX_VIDEO_DURATION_FREE', 120), // 2 minutes in seconds
            'premium' => env('MAX_VIDEO_DURATION_PREMIUM', 900), // 15 minutes in seconds
        ],
        'size' => [
            'free' => env('MAX_VIDEO_SIZE_FREE', 209715200), // 200 MB in bytes
            'premium' => env('MAX_VIDEO_SIZE_PREMIUM', 2147483648), // 2 GB in bytes
        ],
        'fps' => [
            'free' => env('MAX_FPS_FREE', 2),
            'premium' => env('MAX_FPS_PREMIUM', 30),
        ],
        'daily_operations' => [
            'free' => env('MAX_DAILY_OPERATIONS_FREE', 3),
        ],
        'allowed_mimes' => [
            'video/mp4',
            'video/mpeg',
            'video/quicktime',
            'video/x-msvideo',
            'video/x-matroska',
            'video/webm',
        ],
        'allowed_extensions' => ['mp4', 'mov', 'avi', 'mkv', 'webm', 'mpeg'],
    ],
];
