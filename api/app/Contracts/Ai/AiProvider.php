<?php

namespace App\Contracts\Ai;

interface AiProvider
{
    public function name(): string;

    /**
     * @param  array<int, array{title: string, content: string}>  $context
     * @return array{answer: string, prompt_tokens: int, completion_tokens: int}
     */
    public function answer(string $system, string $question, array $context): array;
}
