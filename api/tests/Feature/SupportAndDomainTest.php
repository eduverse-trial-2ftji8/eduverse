<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Services\Networking\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeDnsResolver;
use Tests\TestCase;

class SupportAndDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_opens_a_ticket_and_the_teacher_answers_it(): void
    {
        Mail::fake();
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');

        $ticket = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/support/tickets', [
                'subject' => 'Cannot open lesson 3',
                'body' => 'The video keeps buffering.',
                'priority' => 'high',
            ])->assertCreated()->json('ticket');

        $this->actingAsTenant($owner, $tenant)
            ->getJson('/api/v1/teacher/support/tickets')
            ->assertOk()
            ->assertJsonPath('data.0.id', $ticket['id']);

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/support/tickets/'.$ticket['id'].'/reply', [
                'body' => 'We fixed the CDN, please try again.',
            ])->assertCreated();

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($student->email) && $mail->viewName === 'support-reply');

        $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/support/tickets/'.$ticket['id'].'/reply', ['body' => 'It works now, thanks.'])
            ->assertCreated();

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/support/tickets/'.$ticket['id'].'/close')
            ->assertOk()
            ->assertJsonPath('ticket.status', 'closed');
    }

    public function test_a_student_cannot_read_another_students_ticket(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');
        $student = $this->makeStudent($tenant, 'Nada', 'nada@student.test');
        $other = $this->makeStudent($tenant, 'Hany', 'hany@student.test');

        $ticket = $this->actingAsTenant($student, $tenant)
            ->postJson('/api/v1/student/support/tickets', ['subject' => 'Help', 'body' => 'Need help'])
            ->json('ticket');

        $this->actingAsTenant($other, $tenant)
            ->postJson('/api/v1/student/support/tickets/'.$ticket['id'].'/reply', ['body' => 'hijack'])
            ->assertForbidden();
    }

    public function test_a_custom_domain_is_verified_through_a_txt_record(): void
    {
        [$tenant, $owner] = $this->makeTenant('academy', 'Academy', 'owner@teacher.test');

        $created = $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/domains', ['host' => 'learn.academy.test', 'type' => 'custom'])
            ->assertCreated()
            ->json();

        $name = $created['instructions']['name'];
        $token = $created['instructions']['value'];

        $resolver = (new FakeDnsResolver())->with($name, ['unrelated-value']);
        $this->app->instance(DnsResolver::class, $resolver);

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/domains/'.$created['domain']['id'].'/verify')
            ->assertStatus(422)
            ->assertJsonPath('code', 'dns_record_missing');

        $resolver->with($name, [$token]);

        $this->actingAsTenant($owner, $tenant)
            ->postJson('/api/v1/teacher/domains/'.$created['domain']['id'].'/verify')
            ->assertOk()
            ->assertJsonPath('verified', true);

        $this->assertDatabaseHas('tenants', ['id' => $tenant->id, 'custom_domain' => 'learn.academy.test']);
    }
}
