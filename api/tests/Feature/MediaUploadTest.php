<?php

namespace Tests\Feature;

use App\Models\LessonResource;
use App\Models\MediaAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_teacher_uploads_a_file_and_gets_a_short_lived_url(): void
    {
        Storage::fake('local');
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->post('/api/v1/teacher/media', [
                'file' => UploadedFile::fake()->create('worksheet.pdf', 120, 'application/pdf'),
                'kind' => 'document',
            ])->assertCreated();

        $asset = $response->json('asset');
        $this->assertNotEmpty($asset['url']);
        $this->assertStringContainsString('tenants/'.$tenant->id.'/', $asset['path']);
        $this->assertDatabaseHas('media_assets', ['id' => $asset['id'], 'tenant_id' => $tenant->id]);

        $this->actingAsTenant($owner, $tenant)
            ->getJson('/api/v1/teacher/media/'.$asset['id'].'/url')
            ->assertOk()
            ->assertJsonPath('expires_in_minutes', 30);
    }

    public function test_uploads_are_isolated_between_tenants(): void
    {
        Storage::fake('local');
        [$tenantA, $ownerA] = $this->makeTenant('alpha', 'Alpha', 'owner@alpha.test');
        [$tenantB, $ownerB] = $this->makeTenant('beta', 'Beta', 'owner@beta.test');

        $asset = $this->actingAsTenant($ownerA, $tenantA)
            ->post('/api/v1/teacher/media', ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->json('asset');

        $this->actingAsTenant($ownerB, $tenantB)
            ->getJson('/api/v1/teacher/media/'.$asset['id'].'/url')
            ->assertNotFound();
    }

    public function test_the_plan_storage_limit_blocks_a_large_upload(): void
    {
        Storage::fake('local');
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $plan = \App\Support\TenantContext::runAs($tenant->id, fn () => $tenant->subscription->plan);
        $limits = $plan->limits;
        $limits['storage_mb'] = 1;
        $plan->update(['limits' => $limits]);

        $this->actingAsTenant($owner, $tenant)
            ->post('/api/v1/teacher/media', [
                'file' => UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'storage_limit');
    }

    public function test_a_lesson_resource_upload_creates_the_resource_row(): void
    {
        Storage::fake('local');
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $course = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses', ['title' => 'Physics', 'price' => 300])
            ->json('course');

        $lesson = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/courses/'.$course['id'].'/lessons', ['title' => 'Motion', 'type' => 'text'])
            ->json('lesson');

        $response = $this->actingAsTenant($owner, $tenant)
            ->post('/api/v1/teacher/lessons/'.$lesson['id'].'/resources/upload', [
                'file' => UploadedFile::fake()->create('notes.pdf', 40, 'application/pdf'),
                'title' => 'Notes',
            ])->assertCreated();

        $this->assertDatabaseHas('lesson_resources', [
            'lesson_id' => $lesson['id'],
            'path' => $response->json('asset.path'),
            'type' => 'file',
        ]);
    }

    public function test_a_logo_upload_updates_the_tenant_branding(): void
    {
        Storage::fake('local');
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->post('/api/v1/teacher/branding/logo', [
                'file' => UploadedFile::fake()->create('logo.png', 30, 'image/png'),
            ])->assertCreated();

        $this->assertDatabaseHas('tenant_branding', [
            'tenant_id' => $tenant->id,
            'logo_path' => $response->json('branding.logo_path'),
        ]);
    }

    public function test_the_s3_disk_is_used_when_configured(): void
    {
        config(['eduverse.storage.disk' => 's3']);
        Storage::fake('s3');

        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->post('/api/v1/teacher/media', [
                'file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf'),
            ])->assertCreated();

        $asset = MediaAsset::withoutGlobalScopes()->find($response->json('asset.id'));
        $this->assertSame('s3', $asset->disk);
        Storage::disk('s3')->assertExists($asset->path);
    }
}
