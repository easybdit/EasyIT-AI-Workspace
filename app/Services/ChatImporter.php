<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Imports chats exported from ChatGPT (conversations.json) or Open WebUI
 * (chat export JSON). Only titles and message text are read; no code or
 * settings from the file are run.
 */
class ChatImporter
{
    public function import(User $user, string $json): int
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            throw new RuntimeException('This is not a JSON export file.');
        }
        if (isset($data['title']) || isset($data['mapping']) || isset($data['chat'])) {
            $data = [$data];
        }

        $count = 0;
        DB::transaction(function () use ($data, $user, &$count) {
            foreach (array_slice($data, 0, 5000) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                [$title, $messages, $time] = isset($item['mapping'])
                    ? $this->fromChatGpt($item)
                    : $this->fromOpenWebUi($item);
                if (! $messages) {
                    continue;
                }
                $conversation = Conversation::create([
                    'user_id' => $user->id,
                    'title' => mb_substr($title ?: 'Imported chat', 0, 200),
                    'folder' => 'Imported',
                ]);
                foreach ($messages as $m) {
                    $conversation->messages()->create(['role' => $m['role'], 'content' => $m['content'], 'model' => $m['model'] ?? null]);
                }
                if ($time) {
                    $conversation->timestamps = false;
                    $conversation->forceFill(['created_at' => $time, 'updated_at' => $time])->save();
                }
                $count++;
            }
        });

        return $count;
    }

    protected function fromChatGpt(array $item): array
    {
        $mapping = $item['mapping'] ?? [];
        // Follow the branch the user ended on, from current_node back to the root.
        $node = $item['current_node'] ?? array_key_last($mapping);
        $chain = [];
        $guard = 0;
        while ($node && isset($mapping[$node]) && $guard++ < 10000) {
            $chain[] = $mapping[$node];
            $node = $mapping[$node]['parent'] ?? null;
        }
        $messages = [];
        foreach (array_reverse($chain) as $n) {
            $msg = $n['message'] ?? null;
            $role = $msg['author']['role'] ?? null;
            if (! in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $parts = array_filter($msg['content']['parts'] ?? [], 'is_string');
            $text = trim(implode("\n", $parts));
            if ($text !== '') {
                $messages[] = ['role' => $role, 'content' => $text, 'model' => $msg['metadata']['model_slug'] ?? null];
            }
        }
        $time = isset($item['create_time']) ? date('Y-m-d H:i:s', (int) $item['create_time']) : null;

        return [$item['title'] ?? null, $messages, $time];
    }

    protected function fromOpenWebUi(array $item): array
    {
        $chat = $item['chat'] ?? $item;
        $messages = [];
        foreach ($chat['messages'] ?? [] as $m) {
            $content = $m['content'] ?? '';
            if (is_array($content)) {
                $content = collect($content)->where('type', 'text')->pluck('text')->implode("\n");
            }
            if (in_array($m['role'] ?? null, ['user', 'assistant'], true) && trim($content) !== '') {
                $messages[] = ['role' => $m['role'], 'content' => $content, 'model' => $m['model'] ?? null];
            }
        }
        $ts = $item['created_at'] ?? $chat['timestamp'] ?? null;
        $time = is_numeric($ts) ? date('Y-m-d H:i:s', (int) ($ts > 1e12 ? $ts / 1000 : $ts)) : null;

        return [$item['title'] ?? $chat['title'] ?? null, $messages, $time];
    }
}
