<?php

return [
    // The product name shown everywhere. Each team can override it on the
    // Branding page (white-label), so this is only the default.
    'name' => env('EASYIT_NAME', env('APP_NAME', 'EasyIT AI Workspace')),

    // 'selfhosted': one organisation, sign-up by invite only.
    // 'saas': anyone can sign up and gets their own team (tenant).
    'mode' => env('EASYIT_MODE', 'selfhosted'),

    // Where Ollama runs, if it is not on this computer. The setup page also tries the usual addresses.
    'ollama_url' => env('OLLAMA_URL'),

    // Set in the Docker image: inside a container, 127.0.0.1 is the container itself.
    'in_docker' => env('EASYIT_IN_DOCKER', false),

    // Open sign-up. Off by default: the first account (the owner) can always be made,
    // everyone else joins with an invite link or is added by an admin. Turn it on only
    // with signup approval on (Admin > Settings), or for SaaS.
    'allow_registration' => filter_var(env('EASYIT_ALLOW_REGISTRATION', false), FILTER_VALIDATE_BOOLEAN),

    // The first account needs the one-time setup code the installer shows
    // (php artisan easyit:setup-code). The desktop app turns this off: it only listens on this computer.
    'setup_code' => filter_var(env('EASYIT_SETUP_CODE', true), FILTER_VALIDATE_BOOLEAN),

    'files_disk' => env('EASYIT_FILES_DISK', 'local'),
    'max_upload_kb' => (int) env('EASYIT_MAX_UPLOAD_KB', 20480),

    'rag' => [
        'chunk_words' => 350,
        'overlap_words' => 50,
        'top_k' => 5,
    ],

    'default_embedding_models' => [
        'ollama' => 'nomic-embed-text',
        'openai' => 'text-embedding-3-small',
        'gemini' => 'text-embedding-004',
        'together' => 'BAAI/bge-base-en-v1.5',
        'custom' => 'text-embedding-3-small',
    ],

    'agent' => [
        'max_steps' => 6,
    ],

    // Price per 1M tokens in USD, used when the package gives no cost.
    // Keep this list short and update it from each provider's price page.
    'prices' => [
        // 'gpt-6-luna' => ['in' => 0.10, 'out' => 0.40],
    ],

    // Desktop app: the keys v0.1.4 installers shipped with. They are not secret (anyone with the
    // installer has them) and only read what that version saved; see App\Support\DesktopKey.
    'desktop_older_keys' => [
        'base64:RSUAkDREjVFCMdua8ahDOK4sAWdQogLhaeEELqqvA5g=', // v0.1.4 Windows
        'base64:zpKzweu5W8Hxp9mqKjtz6yWDPy1h4NosQ2T4uPqB+d0=', // v0.1.4 Linux
        'base64:fvydryDurMg/uQGQjQa1NQk2uEAcHBU/770+1Td66cc=', // v0.1.4 macOS
    ],

    'locales' => ['en' => 'English', 'bn' => 'বাংলা'],
];
