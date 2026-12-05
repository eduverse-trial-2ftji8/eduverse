<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\DocumentChunk;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Invitation;
use App\Models\KnowledgeSource;
use App\Models\Lead;
use App\Models\LiveSession;
use App\Models\Role;
use App\Models\TenantBranding;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Meetings\LiveKitTokenService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OperationsController extends Controller
{
    public function __construct(protected AuditLogger $audit) {}

    public function groups()
    {
        return response()->json([
            'groups' => Group::withCount('memberships')->orderBy('name')->get(),
        ]);
    }

    public function storeGroup(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject_id' => ['nullable', 'exists:subjects,id'],
            'level_id' => ['nullable', 'exists:academic_levels,id'],
            'instructor_id' => ['nullable', 'exists:users,id'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'schedule' => ['nullable', 'array'],
        ]);

        return response()->json(['group' => Group::create($data + ['status' => 'active'])], 201);
    }

    public function addGroupMember(Request $request, Group $group)
    {
        $data = $request->validate(['student_user_id' => ['required', 'exists:users,id']]);

        $count = $group->memberships()->where('status', 'active')->count();
        if ($count >= $group->capacity) {
            return response()->json(['message' => 'Group is full.', 'code' => 'group_full'], 422);
        }

        $membership = GroupMembership::firstOrCreate(
            ['group_id' => $group->id, 'student_user_id' => $data['student_user_id']],
            ['status' => 'active', 'joined_at' => now()]
        );

        return response()->json(['membership' => $membership], 201);
    }

    public function attendance(Request $request)
    {
        $data = $request->validate([
            'group_id' => ['nullable', 'exists:groups,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = AttendanceRecord::query()->with('student:id,name');

        if (! empty($data['group_id'])) {
            $query->where('group_id', $data['group_id']);
        }
        if (! empty($data['from'])) {
            $query->whereDate('date', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->whereDate('date', '<=', $data['to']);
        }

        return response()->json($query->orderByDesc('date')->paginate(50));
    }

    public function markAttendance(Request $request)
    {
        $data = $request->validate([
            'group_id' => ['required', 'exists:groups,id'],
            'date' => ['required', 'date'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_user_id' => ['required', 'exists:users,id'],
            'records.*.status' => ['required', 'in:present,absent,late,excused'],
            'records.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $saved = [];
        foreach ($data['records'] as $record) {
            $saved[] = AttendanceRecord::updateOrCreate(
                [
                    'tenant_id' => TenantContext::id(),
                    'group_id' => $data['group_id'],
                    'student_user_id' => $record['student_user_id'],
                    'date' => $data['date'],
                ],
                [
                    'status' => $record['status'],
                    'notes' => $record['notes'] ?? null,
                    'marked_by' => $request->user()->id,
                ]
            );
        }

        $this->audit->log('attendance.marked', null, [], ['group_id' => $data['group_id'], 'date' => $data['date'], 'count' => count($saved)], $request);

        return response()->json(['saved' => count($saved), 'records' => $saved]);
    }

    public function sessions()
    {
        return response()->json(['sessions' => LiveSession::with('group:id,name')->orderBy('starts_at')->paginate(25)]);
    }

    public function storeSession(Request $request, LiveKitTokenService $livekit)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'provider' => ['required', 'in:livekit,zoom,google_meet,external'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'join_url' => ['nullable', 'url'],
        ]);

        if ($data['provider'] === 'livekit' && ! $livekit->configured()) {
            return response()->json([
                'message' => 'LiveKit is not configured. Add LIVEKIT_URL, LIVEKIT_API_KEY and LIVEKIT_API_SECRET.',
                'code' => 'livekit_not_configured',
            ], 422);
        }

        $session = LiveSession::create([
            'title' => $data['title'],
            'provider' => $data['provider'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'] ?? null,
            'group_id' => $data['group_id'] ?? null,
            'course_id' => $data['course_id'] ?? null,
            'join_url' => $data['join_url'] ?? null,
            'room_name' => $data['provider'] === 'livekit' ? 'room-'.Str::lower(Str::random(12)) : null,
            'host_id' => $request->user()->id,
            'status' => 'scheduled',
        ]);

        return response()->json(['session' => $session], 201);
    }

    public function staff()
    {
        return response()->json([
            'staff' => TenantMembership::where('tenant_id', TenantContext::id())->with('user:id,name,email')
                ->whereNotIn('role', ['student', 'parent'])
                ->get(),
        ]);
    }

    public function inviteStaff(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'role' => ['required', 'in:teacher_admin,teacher_assistant,instructor,exam_supervisor,content_manager,finance_manager,support_agent'],
        ]);

        $invitation = Invitation::create([
            'tenant_id' => TenantContext::id(),
            'email' => $data['email'],
            'role' => $data['role'],
            'token' => Str::random(48),
            'invited_by' => $request->user()->id,
            'expires_at' => now()->addDays(7),
        ]);

        $this->audit->log('staff.invited', null, [], ['email' => $data['email'], 'role' => $data['role']], $request);

        try {
            app(\App\Services\Mail\NotificationMailer::class)->invitation(
                $data['email'],
                $data['role'],
                rtrim((string) config('eduverse.frontend_url'), '/').'/accept-invitation?token='.$invitation->token,
                $request->user()->name,
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'invitation' => $invitation->only(['id', 'email', 'role', 'expires_at']),
            'accept_path' => '/api/v1/auth/invitations/'.$invitation->token.'/accept',
            'note' => 'Share the accept path with the invitee; they must sign in with that email first.',
        ], 201);
    }

    public function removeStaff(Request $request, User $user)
    {
        TenantMembership::where('tenant_id', TenantContext::id())
            ->where('user_id', $user->id)
            ->whereNotIn('role', ['teacher_owner'])
            ->update(['status' => 'suspended']);

        $this->audit->log('staff.suspended', $user, [], [], $request);

        return response()->json(['status' => 'suspended']);
    }

    public function branding()
    {
        return response()->json(['branding' => TenantBranding::firstOrCreate(['tenant_id' => TenantContext::id()])]);
    }

    public function updateBranding(Request $request)
    {
        $data = $request->validate([
            'logo_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'cover_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'primary_color' => ['sometimes', 'string', 'max:9'],
            'secondary_color' => ['sometimes', 'string', 'max:9'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'socials' => ['sometimes', 'array'],
            'seo' => ['sometimes', 'array'],
        ]);

        $branding = TenantBranding::firstOrCreate(['tenant_id' => TenantContext::id()]);
        $branding->update($data);
        $this->audit->log('branding.updated', $branding, [], $data, $request);

        return response()->json(['branding' => $branding->fresh()]);
    }

    public function announcements()
    {
        return response()->json(['announcements' => Announcement::orderByDesc('id')->paginate(25)]);
    }

    public function storeAnnouncement(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string'],
            'audience' => ['required', 'in:all,group,course,parents'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'course_id' => ['nullable', 'exists:courses,id'],
        ]);

        $announcement = Announcement::create($data + [
            'published_at' => now(),
            'created_by' => $request->user()->id,
        ]);

        try {
            \App\Jobs\SendAnnouncementEmails::dispatch($announcement->id);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['announcement' => $announcement], 201);
    }

    public function leads()
    {
        return response()->json(['leads' => Lead::orderByDesc('id')->paginate(25)]);
    }

    public function storeKnowledge(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:200000'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'lesson_id' => ['nullable', 'exists:lessons,id'],
            'type' => ['nullable', 'in:text,pdf,url,doc'],
        ]);

        $source = KnowledgeSource::create([
            'title' => $data['title'],
            'content' => $data['content'],
            'course_id' => $data['course_id'] ?? null,
            'lesson_id' => $data['lesson_id'] ?? null,
            'type' => $data['type'] ?? 'text',
            'status' => 'ready',
            'created_by' => $request->user()->id,
        ]);

        // Simple paragraph chunking keeps retrieval cheap and deterministic.
        $paragraphs = preg_split('/\n\s*\n/u', trim($data['content'])) ?: [];
        $position = 0;
        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            foreach (str_split($paragraph, 1200) as $piece) {
                DocumentChunk::create([
                    'knowledge_source_id' => $source->id,
                    'position' => $position++,
                    'content' => $piece,
                    'tokens' => (int) ceil(mb_strlen($piece) / 4),
                ]);
            }
        }

        return response()->json(['source' => $source, 'chunks' => $position], 201);
    }

    public function meetingProviders(\App\Services\Meetings\MeetingManager $meetings)
    {
        return response()->json(['providers' => $meetings->catalogue()]);
    }

    public function provisionMeeting(Request $request, \App\Models\LiveSession $session, \App\Services\Meetings\MeetingManager $meetings)
    {
        $data = $request->validate([
            'provider' => ['required', 'in:sandbox,livekit,zoom,google_meet'],
        ]);

        try {
            $provider = $meetings->provider($data['provider']);

            $result = $provider->create([
                'topic' => $session->title,
                'starts_at' => $session->starts_at,
                'duration_minutes' => $session->ends_at
                    ? max(15, (int) $session->starts_at->diffInMinutes($session->ends_at))
                    : 60,
                'timezone' => $session->timezone ?: 'Africa/Cairo',
                'agenda' => 'EDUVERSE live session',
            ]);
        } catch (\App\Services\Meetings\MeetingNotConfiguredException $exception) {
            return response()->json([
                'message' => 'This meeting provider is not configured yet.',
                'code' => 'meeting_not_configured',
                'provider' => $exception->provider,
            ], 422);
        }

        $settings = $session->settings ?? [];
        $settings['meeting'] = $result->toArray();

        $session->update([
            'provider' => $data['provider'],
            'join_url' => $result->joinUrl,
            'room_name' => $result->providerMeetingId,
            'settings' => $settings,
        ]);

        return response()->json([
            'session' => $session->fresh(),
            'meeting' => $result->toArray(),
        ], 201);
    }

    public function domains()
    {
        return response()->json([
            'domains' => \App\Models\TenantDomain::orderBy('id')->get(),
            'txt_prefix' => config('eduverse.security.domain_txt_prefix'),
        ]);
    }

    public function storeDomain(Request $request)
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:190', 'regex:/^(?!-)[a-z0-9-]{1,63}(\.[a-z0-9-]{1,63})+$/i'],
            'type' => ['nullable', 'in:subdomain,custom'],
        ]);

        $host = strtolower($data['host']);

        $domain = \App\Models\TenantDomain::firstOrCreate(
            ['host' => $host],
            [
                'tenant_id' => \App\Support\TenantContext::id(),
                'type' => $data['type'] ?? 'custom',
                'verification_token' => 'eduverse-verify-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(24)),
            ],
        );

        return response()->json([
            'domain' => $domain,
            'instructions' => [
                'type' => 'TXT',
                'name' => config('eduverse.security.domain_txt_prefix').'.'.$host,
                'value' => $domain->verification_token,
            ],
        ], 201);
    }

    public function verifyDomain(Request $request, \App\Models\TenantDomain $domain, \App\Services\Networking\DnsResolver $dns)
    {
        $name = config('eduverse.security.domain_txt_prefix').'.'.$domain->host;
        $records = $dns->txt($name);

        if (! in_array($domain->verification_token, $records, true)) {
            return response()->json([
                'verified' => false,
                'code' => 'dns_record_missing',
                'expected' => ['type' => 'TXT', 'name' => $name, 'value' => $domain->verification_token],
                'found' => $records,
            ], 422);
        }

        $domain->update(['verified_at' => now()]);

        $tenant = \App\Support\TenantContext::tenant();
        if ($tenant && $domain->type === 'custom') {
            $tenant->update(['custom_domain' => $domain->host, 'custom_domain_verified_at' => now()]);
        }

        return response()->json(['verified' => true, 'domain' => $domain->fresh()]);
    }

    public function destroyDomain(\App\Models\TenantDomain $domain)
    {
        $domain->delete();

        return response()->json(['deleted' => true]);
    }

    public function integrations()
    {
        $payments = app(\App\Services\Payments\GatewayManager::class);

        return response()->json([
            'mail' => [
                'driver' => config('mail.default'),
                'from' => config('eduverse.mail.from_address'),
                'ready' => config('mail.default') !== 'log',
            ],
            'storage' => [
                'disk' => config('eduverse.storage.disk'),
                'max_upload_mb' => config('eduverse.storage.max_upload_mb'),
                'ready' => true,
            ],
            'sms' => [
                'driver' => config('eduverse.messaging.sms.driver'),
                'ready' => (bool) config('eduverse.messaging.sms.twilio.sid'),
            ],
            'whatsapp' => [
                'driver' => config('eduverse.messaging.whatsapp.driver'),
                'ready' => (bool) config('eduverse.messaging.whatsapp.phone_number_id'),
            ],
            'ai' => [
                'provider' => config('eduverse.ai.default'),
                'ready' => config('eduverse.ai.default') !== 'openai' || (bool) config('eduverse.ai.providers.openai.api_key'),
            ],
            'video' => [
                'provider' => config('eduverse.video.default'),
                'ready' => config('eduverse.video.default') === 'fake' || (bool) config('eduverse.video.providers.bunny.api_key'),
            ],
            'payments' => [
                'default' => config('eduverse.payments.default'),
                'providers' => collect(config('eduverse.payments.providers'))->keys()->all(),
            ],
        ]);
    }
}
