<?php

return [
    'version' => '2.4.0',
    // Administrators may only monitor hosts on explicitly authorized networks.
    'allowed_cidrs' => array_values(array_filter(array_map('trim', explode(',', (string) env('NETPULSE_ALLOWED_CIDRS', '127.0.0.1/32,::1/128'))))),
    'telegram_token' => env('NETPULSE_TELEGRAM_TOKEN'),
    'telegram_chat_id' => env('NETPULSE_TELEGRAM_CHAT_ID'),
    'notification_email' => env('NETPULSE_NOTIFICATION_EMAIL'),
    'defaults' => [
        'cpu_warning'=>85, 'cpu_critical'=>95, 'ram_warning'=>85, 'ram_critical'=>95,
        'latency_warning'=>100, 'latency_critical'=>250, 'loss_warning'=>33.33, 'loss_critical'=>66.67,
        'jitter_warning'=>30, 'jitter_critical'=>75, 'bandwidth_warning'=>80, 'bandwidth_critical'=>95,
        'poll_interval'=>30, 'retention_days'=>90, 'email_enabled'=>false, 'telegram_enabled'=>false,
    ],
];
