<?php

return [
    // Enable only after a device-specific protocol and network security review.
    'enabled' => env('BIOMETRIC_RECEIVER_ENABLED', false),
    'deployment_mode' => env('BIOMETRIC_DEPLOYMENT_MODE', 'internet'),
    'python' => env('BIOMETRIC_PYTHON'),
    'sdk_reader' => env('BIOMETRIC_SDK_READER'),
    'sdk_directory' => env('BIOMETRIC_SDK_DIRECTORY'),
    'heartbeat_timeout' => (int) env('BIOMETRIC_HEARTBEAT_TIMEOUT', 180),
    // Public origin hosting /iclock/*; a port number alone does not establish TLS support.
    'server_url' => env('BIOMETRIC_SERVER_URL', env('APP_URL', 'http://localhost')),
    'max_bytes' => 65536,
    'max_records' => 500,
];
