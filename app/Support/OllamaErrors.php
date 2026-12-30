<?php

namespace App\Support;

use App\Services\OllamaService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Plain words for what went wrong with Ollama, for the Ollama page and model downloads.
 * The technical detail goes to the log only. Messages are fixed strings, so the page
 * can show them in Bangla too (lang/bn.json).
 */
class OllamaErrors
{
    public const NOT_RUNNING = 'Ollama is not running, or this app cannot reach it. Start Ollama, then press Try again.';

    public const NO_MODEL = 'Ollama could not find a model with this name. Check the name on ollama.com/library.';

    public const NO_SPACE = 'There is not enough free disk space for this model. Free some space, or pick a smaller model.';

    public const NO_INTERNET = 'Ollama could not download the model. Check the internet connection, then press Try again.';

    public const STOPPED = 'The download stopped before it finished. Press Try again: it continues where it stopped.';

    public const CANCELLED = 'Download cancelled.';

    public const OTHER = 'The download did not work. Press Try again. If it keeps failing, the Health page shows the details.';

    /** @return array{code: string, message: string} */
    public static function explain(Throwable $e, string $context = 'ollama'): array
    {
        $msg = $e->getMessage();
        $low = strtolower($msg);

        [$code, $message] = match (true) {
            str_contains($low, 'cancelled') => ['cancelled', self::CANCELLED],
            OllamaService::isUnreachable($e) => ['not_running', self::NOT_RUNNING],
            str_contains($low, 'file does not exist') || str_contains($low, 'manifest unknown') || str_contains($low, 'not found') => ['no_model', self::NO_MODEL],
            str_contains($low, 'no space left') || str_contains($low, 'disk') => ['no_space', self::NO_SPACE],
            str_contains($low, 'dial tcp') || str_contains($low, 'i/o timeout') || str_contains($low, 'tls') || str_contains($low, 'registry') => ['no_internet', self::NO_INTERNET],
            str_contains($low, 'stopped before it finished') => ['stopped', self::STOPPED],
            default => ['other', self::OTHER],
        };

        if ($code !== 'cancelled') {
            Log::warning("Ollama {$context}: ".mb_substr($msg, 0, 1000));
        }

        return ['code' => $code, 'message' => $message];
    }
}
