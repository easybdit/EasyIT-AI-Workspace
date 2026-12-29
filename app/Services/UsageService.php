<?php

namespace App\Services;

use App\Models\UsageRecord;
use EasyAI\LaravelAI\Contracts\AIResponseInterface;

class UsageService
{
    public function cost(AIResponseInterface $response): float
    {
        if (method_exists($response, 'getEstimatedCost') && ($cost = $response->getEstimatedCost()) !== null) {
            return (float) $cost;
        }
        $price = config('easywebui.prices.' . $response->getModel());
        if (! $price) {
            return 0.0;
        }

        return ($response->getPromptTokens() * $price['in'] + $response->getCompletionTokens() * $price['out']) / 1_000_000;
    }

    public function record(int $teamId, ?int $userId, AIResponseInterface $response, string $source = 'chat'): UsageRecord
    {
        return UsageRecord::withoutGlobalScopes()->create([
            'team_id' => $teamId,
            'user_id' => $userId,
            'provider' => $response->getProvider() ?: 'unknown',
            'model' => $response->getModel(),
            'source' => $source,
            'prompt_tokens' => $response->getPromptTokens(),
            'completion_tokens' => $response->getCompletionTokens(),
            'cost_usd' => $this->cost($response),
        ]);
    }
}
