<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiProvider;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsage;
use App\Models\CourseEnrollment;
use App\Models\DocumentChunk;
use App\Models\KnowledgeSource;
use App\Models\User;
use App\Support\TenantContext;

class AiService
{
    public function provider(?string $name = null): AiProvider
    {
        $name = $name ?: (string) config('eduverse.ai.default');
        $class = config('eduverse.ai.providers.'.$name.'.class');

        if (! $class || ! class_exists($class)) {
            throw new \RuntimeException('Unknown AI provider: '.$name);
        }

        return app($class);
    }

    /**
     * Tenant-scoped, entitlement-scoped retrieval. A student only retrieves
     * chunks from courses they are enrolled in; staff see the whole tenant.
     */
    public function retrieve(User $user, string $question, int $limit = 5): array
    {
        $tenantId = TenantContext::id();
        $terms = $this->terms($question);

        $query = DocumentChunk::query()->where('tenant_id', $tenantId);

        $isStaff = $user->memberships()
            ->where('tenant_id', $tenantId)
            ->whereIn('role', ['teacher_owner', 'teacher_admin', 'teacher_assistant', 'instructor', 'content_manager'])
            ->where('status', 'active')
            ->exists();

        if (! $isStaff && ! $user->isPlatformStaff()) {
            $courseIds = CourseEnrollment::query()
                ->where('tenant_id', $tenantId)
                ->where('student_user_id', $user->id)
                ->where('status', 'active')
                ->pluck('course_id');

            $sourceIds = KnowledgeSource::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('course_id', $courseIds)
                ->pluck('id');

            $query->whereIn('knowledge_source_id', $sourceIds);
        }

        $chunks = $query->limit(300)->get();
        $scored = [];

        foreach ($chunks as $chunk) {
            $score = 0;
            $haystack = mb_strtolower($chunk->content);
            foreach ($terms as $term) {
                if ($term !== '' && mb_strpos($haystack, $term) !== false) {
                    $score++;
                }
            }
            if ($score > 0) {
                $scored[] = ['score' => $score, 'chunk' => $chunk];
            }
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $scored = array_slice($scored, 0, $limit);

        $titles = KnowledgeSource::whereIn('id', array_map(fn ($s) => $s['chunk']->knowledge_source_id, $scored))
            ->pluck('title', 'id');

        return array_map(fn ($s) => [
            'title' => (string) ($titles[$s['chunk']->knowledge_source_id] ?? 'Source'),
            'content' => $s['chunk']->content,
            'knowledge_source_id' => $s['chunk']->knowledge_source_id,
            'chunk_id' => $s['chunk']->id,
        ], $scored);
    }

    protected function terms(string $question): array
    {
        $clean = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', mb_strtolower($question)) ?? $question;
        $parts = preg_split('/\s+/u', $clean) ?: [];

        return array_values(array_filter($parts, fn ($t) => mb_strlen($t) >= 3));
    }

    public function ask(User $user, string $question, ?int $conversationId = null): array
    {
        $tenantId = TenantContext::id();
        $context = $this->retrieve($user, $question);

        $conversation = $conversationId
            ? AiConversation::findOrFail($conversationId)
            : AiConversation::create([
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'context_type' => 'general',
                'title' => mb_substr($question, 0, 60),
            ]);

        AiMessage::create([
            'tenant_id' => $tenantId,
            'ai_conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $question,
        ]);

        $system = 'You are the EDUVERSE teaching assistant. Answer only from the provided course material. '
            .'If the material does not contain the answer, say that the material does not cover it. '
            .'Answer in the language of the question.';

        $result = $this->provider()->answer($system, $question, $context);

        $insufficient = $result['answer'] === 'INSUFFICIENT_SOURCES';

        $reply = AiMessage::create([
            'tenant_id' => $tenantId,
            'ai_conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $insufficient
                ? 'INSUFFICIENT_SOURCES'
                : $result['answer'],
            'citations' => array_map(fn ($c) => [
                'title' => $c['title'],
                'knowledge_source_id' => $c['knowledge_source_id'],
                'chunk_id' => $c['chunk_id'],
            ], $context),
            'tokens' => $result['prompt_tokens'] + $result['completion_tokens'],
        ]);

        AiUsage::create([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'feature' => 'student_assistant',
            'prompt_tokens' => $result['prompt_tokens'],
            'completion_tokens' => $result['completion_tokens'],
            'cost' => 0,
        ]);

        return [
            'conversation_id' => $conversation->id,
            'answer' => $reply->content,
            'grounded' => ! $insufficient,
            'citations' => $reply->citations,
        ];
    }
}
