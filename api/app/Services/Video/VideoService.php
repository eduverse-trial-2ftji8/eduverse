<?php

namespace App\Services\Video;

use App\Contracts\Video\VideoProvider;
use App\Models\CourseEnrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Models\VideoAsset;
use App\Models\VideoPlaybackSession;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class VideoService
{
    public function provider(?string $name = null): VideoProvider
    {
        $name = $name ?: (string) config('eduverse.video.default');
        $class = config('eduverse.video.providers.'.$name.'.class');

        if (! $class || ! class_exists($class)) {
            throw new \RuntimeException('Unknown video provider: '.$name);
        }

        return app($class);
    }

    /**
     * Server-side entitlement check before any playback URL is signed.
     */
    public function canWatch(User $user, VideoAsset $asset): bool
    {
        if (TenantContext::id() !== $asset->tenant_id) {
            return false;
        }

        if ($user->isPlatformStaff()) {
            return true;
        }

        $isStaff = $user->memberships()
            ->where('tenant_id', $asset->tenant_id)
            ->whereIn('role', ['teacher_owner', 'teacher_admin', 'teacher_assistant', 'instructor', 'exam_supervisor', 'content_manager'])
            ->where('status', 'active')
            ->exists();

        if ($isStaff) {
            return true;
        }

        $lessons = Lesson::withoutGlobalScopes()->where('video_asset_id', $asset->id)->get();

        foreach ($lessons as $lesson) {
            if ($lesson->is_free) {
                return true;
            }

            $enrolled = CourseEnrollment::withoutGlobalScopes()
                ->where('tenant_id', $asset->tenant_id)
                ->where('course_id', $lesson->course_id)
                ->where('student_user_id', $user->id)
                ->where('status', 'active')
                ->exists();

            if ($enrolled) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{url: string, expires_at: string, session_token: string}
     */
    public function issuePlayback(User $user, VideoAsset $asset): array
    {
        if (! $this->canWatch($user, $asset)) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Not entitled to this video.');
        }

        $ttl = 7200;
        $token = Str::random(64);

        VideoPlaybackSession::create([
            'tenant_id' => $asset->tenant_id,
            'video_asset_id' => $asset->id,
            'user_id' => $user->id,
            'token' => $token,
            'ip' => request()->ip(),
            'expires_at' => Carbon::now()->addSeconds($ttl),
        ]);

        $url = $this->provider($asset->provider)->signedPlaybackUrl($asset, $ttl);

        return [
            'url' => $url,
            'expires_at' => Carbon::now()->addSeconds($ttl)->toIso8601String(),
            'session_token' => $token,
        ];
    }
}
