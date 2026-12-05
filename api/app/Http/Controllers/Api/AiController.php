<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiService;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(protected AiService $ai) {}

    public function ask(Request $request)
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'conversation_id' => ['nullable', 'integer', 'exists:ai_conversations,id'],
        ]);

        try {
            return response()->json($this->ai->ask($request->user(), $data['question'], $data['conversation_id'] ?? null));
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'AI provider unavailable.',
                'code' => 'ai_unavailable',
                'detail' => $e->getMessage(),
            ], 503);
        }
    }

    public function provider()
    {
        return response()->json([
            'provider' => config('eduverse.ai.default'),
            'model' => config('eduverse.ai.providers.openai.model'),
            'note' => 'The extractive provider answers only from indexed course material and cites it.',
        ]);
    }
}
