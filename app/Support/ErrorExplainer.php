<?php

namespace App\Support;

use App\Models\Provider;
use Throwable;

/** Turns provider errors into plain words, with a button that leads to the fix (for admins). */
class ErrorExplainer
{
    public static function explain(Throwable $e, ?Provider $provider, ?string $model, bool $isAdmin): array
    {
        $msg = $e->getMessage();
        $low = strtolower($msg);
        $name = $provider?->name ?? 'The AI provider';
        $isOllama = $provider?->driver === 'ollama';
        $providerPage = $provider ? ($isOllama ? route('admin.ollama.show', $provider) : route('admin.providers.index')) : null;
        $action = fn (string $label, ?string $url) => $isAdmin && $url ? ['label' => $label, 'url' => $url] : null;

        if (str_contains($msg, 'Connection refused') || str_contains($msg, 'Could not resolve') || str_contains($msg, 'cURL error 7') || str_contains($msg, 'cURL error 6') || str_contains($low, 'failed to connect')) {
            return [
                'message' => $isOllama
                    ? 'Ollama is not running, so there is no AI to answer. Start the Ollama app on its computer, then send your message again.'
                    : "{$name} could not be reached. Check the internet connection, then try again.",
                'action' => $action($isOllama ? 'Open Ollama settings' : 'Check providers', $providerPage),
            ];
        }
        if ($isOllama && (str_contains($low, 'not found') || str_contains($low, 'pull'))) {
            return [
                'message' => "The model {$model} is not installed on Ollama yet.".($isAdmin ? ' Install it, or pick another model above.' : ' Pick another model above, or ask an admin to install it.'),
                'action' => $action('Install the model', $providerPage),
            ];
        }
        if (str_contains($msg, '401') || str_contains($msg, '403') || str_contains($low, 'api key') || str_contains($low, 'unauthorized') || str_contains($low, 'invalid x-api-key')) {
            return [
                'message' => "{$name} did not accept its API key. The key may be wrong, expired or out of credit.".($isAdmin ? '' : ' Please tell an admin.'),
                'action' => $action('Update the key', $providerPage),
            ];
        }
        if (str_contains($msg, '429') || str_contains($low, 'rate limit') || str_contains($low, 'too many requests')) {
            return ['message' => "{$name} is getting too many requests right now. Wait a minute and try again, or pick another model.", 'action' => null];
        }
        if (str_contains($msg, '402') || str_contains($low, 'insufficient_quota') || str_contains($low, 'billing') || str_contains($low, 'credit')) {
            return [
                'message' => "The {$name} account has run out of credit.".($isAdmin ? ' Add credit on the provider\'s website, or use another model.' : ' Please tell an admin.'),
                'action' => $action('Check providers', route('admin.providers.index')),
            ];
        }
        if (str_contains($low, 'context') && (str_contains($low, 'length') || str_contains($low, 'too long') || str_contains($low, 'maximum'))) {
            return ['message' => 'This chat has become too long for the model. Start a new chat, or use a model that reads more text at once.', 'action' => null];
        }
        if (str_contains($low, 'timed out') || str_contains($low, 'timeout') || str_contains($msg, 'cURL error 28')) {
            return [
                'message' => $isOllama
                    ? 'The model took too long to answer. On a computer without a GPU, a smaller model answers much faster.'
                    : "{$name} took too long to answer. Try again in a moment.",
                'action' => $isOllama ? $action('See smaller models', $providerPage) : null,
            ];
        }

        return ['message' => "{$name} returned an error: ".mb_substr($msg, 0, 300), 'action' => null];
    }
}
