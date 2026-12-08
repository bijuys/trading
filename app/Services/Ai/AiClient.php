<?php

namespace App\Services\Ai;

use App\Services\TwConfig;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Provider-agnostic chat completion. Configure in Admin → Settings → AI or .env:
 * openai | anthropic | gemini | openai_compatible (Groq, OpenRouter, DeepSeek, Together, Ollama ...).
 */
class AiClient
{
    public function isConfigured(): bool
    {
        return TwConfig::isSet('ai.api_key') || ($this->provider() === 'openai_compatible' && TwConfig::isSet('ai.base_url'));
    }

    public function provider(): string
    {
        return (string) TwConfig::get('ai.provider', 'openai');
    }

    public function model(): string
    {
        return (string) (TwConfig::get('ai.model') ?: config('tradingwise.default_models.'.$this->provider(), 'gpt-4.1-mini'));
    }

    /**
     * @param  array<int,array{role:string,content:string}>  $messages  user/assistant turns, oldest first
     */
    public function chat(string $system, array $messages, ?int $maxTokens = null): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('AI assistant is not configured yet. Ask the admin to add an API key.');
        }
        $maxTokens ??= TwConfig::int('ai.max_tokens', 700);
        $key = (string) TwConfig::get('ai.api_key');

        $text = match ($this->provider()) {
            'anthropic' => $this->anthropic($key, $system, $messages, $maxTokens),
            'gemini' => $this->gemini($key, $system, $messages, $maxTokens),
            'openai_compatible' => $this->openAi(rtrim((string) TwConfig::get('ai.base_url'), '/'), $key, $system, $messages, $maxTokens),
            default => $this->openAi('https://api.openai.com/v1', $key, $system, $messages, $maxTokens),
        };

        $text = trim((string) $text);
        if ($text === '') {
            throw new RuntimeException('The AI provider returned an empty answer.');
        }

        return $text;
    }

    private function openAi(string $base, string $key, string $system, array $messages, int $maxTokens): ?string
    {
        $req = Http::timeout(60)->acceptJson();
        if ($key !== '') {
            $req = $req->withToken($key);
        }
        $res = $req->post($base.'/chat/completions', [
            'model' => $this->model(),
            'max_tokens' => $maxTokens,
            'temperature' => 0.4,
            'messages' => array_merge([['role' => 'system', 'content' => $system]], $messages),
        ]);
        $this->guard($res);

        return $res->json('choices.0.message.content');
    }

    private function anthropic(string $key, string $system, array $messages, int $maxTokens): ?string
    {
        $res = Http::timeout(60)->acceptJson()->withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => '2023-06-01',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model' => $this->model(),
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => $messages,
        ]);
        $this->guard($res);

        return collect($res->json('content', []))->where('type', 'text')->pluck('text')->implode("\n");
    }

    private function gemini(string $key, string $system, array $messages, int $maxTokens): ?string
    {
        $res = Http::timeout(60)->acceptJson()
            ->withHeaders(['x-goog-api-key' => $key])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($this->model()).':generateContent', [
                'system_instruction' => ['parts' => [['text' => $system]]],
                'contents' => array_map(fn ($m) => [
                    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => $m['content']]],
                ], $messages),
                'generationConfig' => ['maxOutputTokens' => $maxTokens, 'temperature' => 0.4],
            ]);
        $this->guard($res);

        return collect($res->json('candidates.0.content.parts', []))->pluck('text')->implode('');
    }

    private function guard($res): void
    {
        if (! $res->successful()) {
            $msg = $res->json('error.message') ?? $res->json('message') ?? ('HTTP '.$res->status());
            throw new RuntimeException('AI provider error: '.mb_substr((string) $msg, 0, 300));
        }
    }
}
