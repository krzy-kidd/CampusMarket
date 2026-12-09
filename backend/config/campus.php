<?php

return [
    'wmsu_email_domain' => env('WMSU_EMAIL_DOMAIN', 'wmsu.edu.ph'),
    'frontend_url' => trim(explode(',', (string) env('FRONTEND_URL', 'http://127.0.0.1:5173'))[0])
        ?: 'http://127.0.0.1:5173',
    'meetup_timezone' => 'Asia/Manila',
    'cor_max_file_size_kilobytes' => (int) env('COR_MAX_FILE_SIZE_KILOBYTES', 10240),
    'listing_image_disk' => env('LISTING_IMAGE_DISK', 'public'),
    'single_device_activity_minutes' => (int) env('SINGLE_DEVICE_ACTIVITY_MINUTES', 2),
];
