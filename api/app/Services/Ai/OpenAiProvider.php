<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProvider;
use App\Services\Payments\GatewayNotConfiguredException;
use Illuminate\Support\Facades\Http;

class OpenAiProvider implements AiProvider
{
    public function name(): string
    {
        return 'openai';
    }

    public function answer(string $system, string $question, array $context): array
    {
        $key = (string) config('eduverse.ai.providers.openai.api_key');

        if ($key === '') {
            throw new GatewayNotConfiguredException('OpenAI is not configured: missing OPENAI_API_KEY.');
        }

        $contextText = '';
        foreach ($context as $i => $chunk) {
            $contextText .= '['.($i + 1).'] '.$chunk['title']."\n".$chunk['content']."\n\n";
        }

        $response = Http::withToken($key)
            ->timeout(45)
            ->post(rtrim((string) config('eduverse.ai.providers.openai.base_url'), '/').'/chat/completions', [
                'model' => config('eduverse.ai.providers.openai.model'),
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => "Context:\n".$contextText."\nQuestion: ".$question],
                ],
            ])->throw()->json();

        return [
            'answer' => (string) data_get($response, 'choices.0.message.content', ''),
            'prompt_tokens' => (int) data_get($response, 'usage.prompt_tokens', 0),
            'completion_tokens' => (int) data_get($response, 'usage.completion_tokens', 0),
        ];
    }
}
