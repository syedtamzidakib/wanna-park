<?php
/**
 * Wanna Park — application settings.
 *
 * Most installs never need to edit this file.
 * Business policies (grace period, refunds, overstay…) live in the `settings`
 * database table and are edited from Admin → Settings.
 */
return [
    'name'        => 'Wanna Park',
    'tagline'     => 'Book your parking before you arrive.',
    'timezone'    => 'Asia/Dhaka',
    'currency'    => '৳',

    // Leave null to auto-detect (works for http://localhost/wanna-park/).
    // Set e.g. '/wanna-park' or '' (if installed at the web root) to force it.
    'base_url'    => null,

    // Show detailed PHP errors in the browser. Keep false for demos;
    // errors are always written to storage/logs/app.log.
    'debug'       => false,

    // Secret used by the simulated LoRa gateway endpoint (api/iot/ingest.php).
    // A real gateway would send this value in the X-Gateway-Key header.
    'iot_gateway_key' => 'wp-demo-gateway-key-change-me',

    // Map tiles (need internet). The rest of the app works offline.
    'map_tiles'   => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', // free, no API key
    'map_center'  => [24.8949, 91.8687], // Sylhet

    'upload_max_bytes' => 2 * 1024 * 1024,
];
