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

    'allow_registration' => (bool) env('EASYIT_ALLOW_REGISTRATION', true),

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

    'locales' => ['en' => 'English', 'bn' => 'বাংলা'],
];
