<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Models\CourseEnrollment;
use App\Models\GroupMembership;
use App\Models\GuardianRelationship;
use App\Models\User;
use App\Services\Mail\NotificationMailer;
use App\Support\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Fan-out for announcements. Runs on the queue so a large class does not slow
 * the request that published the announcement.
 */
class SendAnnouncementEmails implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $announcementId, public ?int $tenantId = null) {}

    public function handle(NotificationMailer $mailer): void
    {
        $announcement = Announcement::withoutGlobalScopes()->find($this->announcementId);

        if (! $announcement) {
            return;
        }

        $tenantId = $this->tenantId ?? $announcement->tenant_id;

        TenantContext::runAs($tenantId, function () use ($announcement, $mailer) {
            foreach ($this->recipients($announcement) as $user) {
                try {
                    $mailer->announcement($announcement, $user);
                } catch (\Throwable $exception) {
                    Log::warning('Announcement email failed', [
                        'announcement' => $announcement->id,
                        'user' => $user->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        });
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    protected function recipients(Announcement $announcement)
    {
        $userIds = match ($announcement->audience) {
            'group' => GroupMembership::where('group_id', $announcement->group_id)->pluck('student_user_id'),
            'course' => CourseEnrollment::where('course_id', $announcement->course_id)->pluck('student_user_id'),
            'parents' => GuardianRelationship::where('status', 'approved')->pluck('parent_user_id'),
            default => CourseEnrollment::pluck('student_user_id'),
        };

        return User::withoutGlobalScopes()
            ->whereIn('id', $userIds->unique()->filter())
            ->where('status', 'active')
            ->get();
    }
}
