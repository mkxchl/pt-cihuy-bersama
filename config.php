<?php
declare(strict_types=1);

return [
    'host' => (string)(getenv('DB_HOST') ?: '127.0.0.1'),
    'port' => (int)(getenv('DB_PORT') ?: 3306),
    'name' => (string)(getenv('DB_NAME') ?: 'pt_cihuy_bersama'),
    'user' => (string)(getenv('DB_USER') ?: 'root'),
    'pass' => (string)(getenv('DB_PASS') ?: ''),
    'setup_key' => (string)(getenv('SETUP_KEY') ?: (getenv('VERCEL') !== false ? '' : 'ganti-kunci-setup')),
    'ssl' => in_array(strtolower((string)getenv('DB_SSL')), ['1', 'true', 'yes', 'on', 'required'], true),
    'ssl_ca' => (string)(getenv('DB_SSL_CA') ?: ''),
];
