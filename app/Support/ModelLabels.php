<?php

namespace App\Support;

use App\Models\Provider;
use App\Models\Team;

/**
 * Friendly names and badges for models, so people pick "Smart · Bangla" instead of "qwen3:8b".
 * Admins can rename any model under Settings; the rest get a sensible automatic label.
 */
class ModelLabels
{
    public const BADGES = ['fast', 'smart', 'bangla', 'vision', 'code', 'thinking', 'files'];

    public static function for(Provider $provider, string $model, ?Team $team = null): array
    {
        // Read the map directly: model names contain dots, which setting() would treat as nesting.
        $custom = ($team?->settings['model_labels'] ?? [])["{$provider->id}:{$model}"] ?? null;
        $auto = self::auto($provider, $model);
        if (is_array($custom)) {
            return [
                'label' => trim((string) ($custom['label'] ?? '')) ?: $auto['label'],
                'badges' => array_values(array_intersect($custom['badges'] ?? $auto['badges'], self::BADGES)),
                'custom' => true,
            ];
        }

        return $auto + ['custom' => false];
    }

    public static function auto(Provider $provider, string $model): array
    {
        $name = strtolower($model);
        $lib = OllamaLibrary::find($model) ?? OllamaLibrary::find(preg_replace('/:latest$/', '', $model));
        $badges = [];
        if ($lib) {
            $map = ['bangla' => 'bangla', 'vision' => 'vision', 'code' => 'code', 'reasoning' => 'thinking', 'embedding' => 'files'];
            foreach ($lib['tags'] as $tag) {
                if (isset($map[$tag])) {
                    $badges[] = $map[$tag];
                }
            }
            $badges[] = $lib['size'] <= 3.5 ? 'fast' : 'smart';
        } else {
            if (preg_match('/mini|flash|haiku|small|lite|nano|instant|8b|3b|1b/', $name)) {
                $badges[] = 'fast';
            } else {
                $badges[] = 'smart';
            }
            if (preg_match('/gpt-4o|gpt-4\.1|gpt-5|claude|gemini|vision|vl|llava|pixtral/', $name)) {
                $badges[] = 'vision';
            }
            if (preg_match('/gpt-5|claude|gemini|qwen|gemma|llama-3|deepseek/', $name)) {
                $badges[] = 'bangla';
            }
            if (preg_match('/coder|code|codestral|devstral/', $name)) {
                $badges[] = 'code';
            }
            if (preg_match('/r1|reason|think|o3|o4|qwq/', $name)) {
                $badges[] = 'thinking';
            }
        }

        return ['label' => self::prettify($model), 'badges' => array_values(array_unique($badges))];
    }

    /** "qwen3:8b" -> "Qwen3 8B", "llama3.2:3b" -> "Llama 3.2 3B", "gpt-4o-mini" -> "GPT-4o mini". */
    public static function prettify(string $model): string
    {
        $model = preg_replace('/:latest$/', '', $model);
        $model = preg_replace('#^.*/#', '', $model);
        [$base, $size] = array_pad(explode(':', $model, 2), 2, null);
        $base = preg_replace('/^(llama|gemma|qwen|phi|mistral)(\d)/i', '$1 $2', $base);
        $words = array_map(function ($w) {
            $lw = strtolower($w);

            return match (true) {
                in_array($lw, ['gpt', 'oss', 'vl'], true) => strtoupper($w),
                in_array($lw, ['mini', 'nano', 'pro', 'flash', 'lite', 'turbo', 'instruct', 'chat'], true) => $lw,
                default => ucfirst($w),
            };
        }, preg_split('/[-_ ]/', $base));
        $label = implode(' ', $words);
        $label = preg_replace('/^GPT (\S+)/', 'GPT-$1', $label);
        $label = preg_replace('/ (\d) (\d)\b/', ' $1.$2', $label);
        $label = str_replace(['Deepseek', 'Openai'], ['DeepSeek', 'OpenAI'], $label);
        $label = str_replace(['Qwen 3', 'Gemma 3', 'Phi 4', 'Qwen 2.5'], ['Qwen3', 'Gemma3', 'Phi-4', 'Qwen2.5'], $label);
        if ($size) {
            $label .= ' '.strtoupper($size);
        }

        return trim($label);
    }
}
