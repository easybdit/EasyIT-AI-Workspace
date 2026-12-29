<?php

namespace App\Services;

use App\Models\Provider;
use EasyAI\LaravelAI\Contracts\AIProviderInterface;
use EasyAI\LaravelAI\Drivers\AnthropicDriver;
use EasyAI\LaravelAI\Drivers\CustomDriver;
use EasyAI\LaravelAI\Drivers\DeepSeekDriver;
use EasyAI\LaravelAI\Drivers\GeminiDriver;
use EasyAI\LaravelAI\Drivers\GroqDriver;
use EasyAI\LaravelAI\Drivers\OllamaDriver;
use EasyAI\LaravelAI\Drivers\OpenAIDriver;
use EasyAI\LaravelAI\Drivers\TogetherDriver;
use EasyAI\LaravelAI\Facades\AI;
use InvalidArgumentException;

/**
 * Builds an easybdit/laraveleasyai driver from a team's own Provider row, so
 * every team uses its own API key and URL instead of the app-wide .env.
 */
class ProviderFactory
{
    public function make(Provider $provider, ?string $model = null): AIProviderInterface
    {
        if (AI::isFaking()) {
            $driver = AI::provider($provider->driver);

            return $model ? $driver->model($model) : $driver;
        }

        $base = config('ai.providers.' . ($provider->driver === 'custom' ? 'openai' : $provider->driver), []);
        $config = array_merge($base, array_filter([
            'driver' => $provider->driver,
            'url' => $provider->url,
            'api_key' => $provider->api_key,
            'model' => $model ?: $provider->default_model,
            'embedding_model' => $provider->embedding_model,
        ], fn ($v) => $v !== null && $v !== ''));

        $driver = match ($provider->driver) {
            'ollama' => new OllamaDriver($config),
            'openai' => new OpenAIDriver($config),
            'anthropic' => new AnthropicDriver($config),
            'gemini' => new GeminiDriver($config),
            'deepseek' => new DeepSeekDriver($config),
            'groq' => new GroqDriver($config),
            'together' => new TogetherDriver($config),
            'custom' => new CustomDriver($config, 'custom:' . $provider->id),
            default => throw new InvalidArgumentException("Unknown driver [{$provider->driver}]"),
        };

        return $model ? $driver->model($model) : $driver;
    }
}
