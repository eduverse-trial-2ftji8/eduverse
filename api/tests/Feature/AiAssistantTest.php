<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\DocumentChunk;
use App\Models\KnowledgeSource;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    protected function seedSource(\App\Models\Tenant $tenant, int $courseId, string $title, string $text): KnowledgeSource
    {
        return TenantContext::runAs($tenant->id, function () use ($tenant, $courseId, $title, $text) {
            $source = KnowledgeSource::create([
                'tenant_id' => $tenant->id,
                'course_id' => $courseId,
                'title' => $title,
                'type' => 'text',
                'content' => $text,
                'status' => 'ready',
            ]);

            DocumentChunk::create([
                'tenant_id' => $tenant->id,
                'knowledge_source_id' => $source->id,
                'position' => 0,
                'content' => $text,
                'tokens' => 20,
            ]);

            return $source;
        });
    }

    public function test_an_enrolled_student_gets_an_answer_with_citations(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@ai.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@ai.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'tenant_id' => $tenant->id, 'title' => 'Math', 'slug' => 'math-ai', 'status' => 'published',
        ]));

        CourseEnrollment::create([
            'tenant_id' => $tenant->id,
            'course_id' => $course->id,
            'student_user_id' => $student->id,
            'status' => 'active',
            'enrolled_at' => now(),
        ]);

        $this->seedSource($tenant, $course->id, 'Limits summary', 'النهاية هي القيمة التي يقترب منها التابع عند اقتراب المتغير.');

        $response = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/ai/ask', ['question' => 'ما هي النهاية؟'])
            ->assertOk();

        $this->assertTrue($response->json('grounded'));
        $this->assertNotEmpty($response->json('citations'));
        $this->assertSame('Limits summary', $response->json('citations.0.title'));
    }

    public function test_ai_refuses_to_answer_without_sources(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@ai.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@ai.test');

        $response = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/ai/ask', ['question' => 'اشرح نظرية الكم'])
            ->assertOk();

        $this->assertFalse($response->json('grounded'));
        $this->assertSame('INSUFFICIENT_SOURCES', $response->json('answer'));
    }

    public function test_ai_never_uses_another_tenants_material(): void
    {
        [$tenantA] = $this->makeTenant('tenant-a', 'Tenant A', 'owner-a@ai.test');
        [$tenantB] = $this->makeTenant('tenant-b', 'Tenant B', 'owner-b@ai.test');

        $student = $this->makeStudent($tenantA, 'Learner A', 'learner-a@ai.test');

        $courseB = TenantContext::runAs($tenantB->id, fn () => Course::create([
            'tenant_id' => $tenantB->id, 'title' => 'Secret', 'slug' => 'secret-ai', 'status' => 'published',
        ]));

        $this->seedSource($tenantB, $courseB->id, 'Tenant B secret notes', 'محتوى سري خاص بالمعلم الآخر عن النهايات.');

        $response = $this->actingAsTenant($student, $tenantA)
            ->postJson('/api/v1/ai/ask', ['question' => 'النهايات'])
            ->assertOk();

        $this->assertFalse($response->json('grounded'));
        $this->assertEmpty($response->json('citations'));
    }

    public function test_a_student_cannot_read_material_from_a_course_they_are_not_enrolled_in(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@ai.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@ai.test');

        $course = TenantContext::runAs($tenant->id, fn () => Course::create([
            'tenant_id' => $tenant->id, 'title' => 'Advanced', 'slug' => 'advanced-ai', 'status' => 'published',
        ]));

        $this->seedSource($tenant, $course->id, 'Advanced notes', 'مادة متقدمة عن النهايات والاشتقاق.');

        $response = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/ai/ask', ['question' => 'النهايات'])
            ->assertOk();

        $this->assertFalse($response->json('grounded'));
    }

    public function test_ai_usage_is_recorded_per_tenant(): void
    {
        [$tenant] = $this->makeTenant('academy', 'Academy', 'owner@ai.test');
        $student = $this->makeStudent($tenant, 'Learner', 'learner@ai.test');

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/ai/ask', ['question' => 'سؤال عام'])
            ->assertOk();

        $this->assertDatabaseHas('ai_usage', ['tenant_id' => $tenant->id, 'feature' => 'student_assistant']);
    }
}
