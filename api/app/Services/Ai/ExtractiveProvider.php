<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProvider;

/**
 * Offline provider used when no AI vendor key is configured (and by the test
 * suite). It never invents an answer: it returns the retrieved passages with
 * their sources, and refuses when nothing relevant was found.
 */
class ExtractiveProvider implements AiProvider
{
    public function name(): string
    {
        return 'extractive';
    }

    public function answer(string $system, string $question, array $context): array
    {
        if (empty($context)) {
            return [
                'answer' => 'INSUFFICIENT_SOURCES',
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
            ];
        }

        $lines = [];
        foreach (array_slice($context, 0, 3) as $i => $chunk) {
            $lines[] = '['.($i + 1).'] '.$chunk['title'].': '.mb_substr(trim($chunk['content']), 0, 400);
        }

        return [
            'answer' => implode("\n\n", $lines),
            'prompt_tokens' => (int) ceil(mb_strlen($question) / 4),
            'completion_tokens' => 0,
        ];
    }
}
