<?php

// Writes the .env that goes inside the desktop app (used by .github/workflows/desktop.yml).
//   php scripts/desktop-env.php 0.1.4
// Each install still keeps its own database and files in the user's app-data folder, and its own key
// for saved API keys (App\Support\DesktopKey).

$version = $argv[1] ?? '0.1.0';
$env = file_get_contents(__DIR__.'/../.env.example');

$values = [
    'APP_NAME' => '"EasyIT AI Workspace"',
    'APP_ENV' => 'production',
    'APP_DEBUG' => 'false',
    'APP_URL' => 'http://localhost',
    'LOG_LEVEL' => 'warning',
    'EASYIT_MODE' => 'selfhosted',
    // One person on one computer: the first account owns it, and others join by invite.
    'EASYIT_ALLOW_REGISTRATION' => 'false',
    // The desktop app only listens on this computer, so no setup code is needed.
    'EASYIT_SETUP_CODE' => 'false',
    'NATIVEPHP_APP_VERSION' => $version,
    'NATIVEPHP_UPDATER_ENABLED' => 'false',
];

foreach ($values as $key => $value) {
    $line = $key.'='.$value;
    $env = preg_match('/^'.$key.'=.*$/m', $env)
        ? preg_replace('/^'.$key.'=.*$/m', $line, $env)
        : rtrim($env)."\n".$line."\n";
}

file_put_contents(__DIR__.'/../.env', $env);
echo "Desktop .env written for version {$version}\n";
