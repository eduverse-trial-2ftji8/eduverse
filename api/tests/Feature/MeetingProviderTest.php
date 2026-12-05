<?php

namespace Tests\Feature;

use App\Models\LiveSession;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MeetingProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_provider_catalogue_reports_what_is_configured(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $response = $this->actingAsTenant($owner, $tenant)
            ->getJson('/api/v1/teacher/meetings/providers')
            ->assertOk();

        $providers = collect($response->json('providers'))->keyBy('key');

        $this->assertTrue($providers['sandbox']['configured']);
        $this->assertFalse($providers['zoom']['configured']);
        $this->assertFalse($providers['google_meet']['configured']);
    }

    public function test_a_zoom_meeting_is_created_for_a_session(): void
    {
        config([
            'eduverse.meetings.zoom.account_id' => 'acct-1',
            'eduverse.meetings.zoom.client_id' => 'client-1',
            'eduverse.meetings.zoom.client_secret' => 'secret-1',
        ]);

        Http::fake([
            'zoom.us/oauth/token*' => Http::response(['access_token' => 'zoom-token', 'expires_in' => 3600]),
            'api.zoom.us/v2/users/me/meetings' => Http::response([
                'id' => 987654321,
                'join_url' => 'https://zoom.us/j/987654321',
                'password' => 'abc123',
            ]),
        ]);

        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $session = TenantContext::runAs($tenant->id, fn () => LiveSession::create([
            'tenant_id' => $tenant->id,
            'provider' => 'sandbox',
            'title' => 'Algebra live class',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'Africa/Cairo',
            'status' => 'scheduled',
            'host_id' => $owner->id,
        ]));

        $response = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/sessions/'.$session->id.'/meeting', ['provider' => 'zoom'])
            ->assertCreated();

        $this->assertSame('https://zoom.us/j/987654321', $response->json('meeting.join_url'));
        $this->assertDatabaseHas('live_sessions', [
            'id' => $session->id,
            'provider' => 'zoom',
            'join_url' => 'https://zoom.us/j/987654321',
        ]);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.zoom.us/v2/users/me/meetings')
            && $request['topic'] === 'Algebra live class');
    }

    public function test_a_google_meet_link_is_created_with_a_refresh_token(): void
    {
        config([
            'eduverse.meetings.google_meet.refresh_token' => 'refresh-1',
            'eduverse.meetings.google_meet.client_id' => 'client-1',
            'eduverse.meetings.google_meet.client_secret' => 'secret-1',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
            'www.googleapis.com/calendar/v3/calendars/primary/events' => Http::response([
                'id' => 'event-1',
                'hangoutLink' => 'https://meet.google.com/abc-defg-hij',
            ]),
        ]);

        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $session = TenantContext::runAs($tenant->id, fn () => LiveSession::create([
            'tenant_id' => $tenant->id,
            'provider' => 'sandbox',
            'title' => 'Physics lab',
            'starts_at' => now()->addDay(),
            'timezone' => 'Africa/Cairo',
            'status' => 'scheduled',
            'host_id' => $owner->id,
        ]));

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/sessions/'.$session->id.'/meeting', ['provider' => 'google_meet'])
            ->assertCreated()
            ->assertJsonPath('meeting.join_url', 'https://meet.google.com/abc-defg-hij');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'conferenceDataVersion')
            || (str_contains($request->url(), 'googleapis.com/calendar') && $request['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet'));
    }

    public function test_an_unconfigured_provider_answers_with_a_clear_error(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $session = TenantContext::runAs($tenant->id, fn () => LiveSession::create([
            'tenant_id' => $tenant->id,
            'provider' => 'sandbox',
            'title' => 'Chemistry',
            'starts_at' => now()->addDay(),
            'timezone' => 'Africa/Cairo',
            'status' => 'scheduled',
            'host_id' => $owner->id,
        ]));

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/sessions/'.$session->id.'/meeting', ['provider' => 'zoom'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'meeting_not_configured');
    }
}
