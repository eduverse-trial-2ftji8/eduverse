<?php

namespace App\Services\Video;

use App\Contracts\Video\VideoProvider;
use App\Models\VideoAsset;

class FakeVideoProvider implements VideoProvider
{
    public function name(): string
    {
        return 'fake';
    }

    public function signedPlaybackUrl(VideoAsset $asset, int $ttlSeconds = 7200): string
    {
        $expires = time() + $ttlSeconds;
        $sig = hash_hmac('sha256', $asset->id.'|'.$expires, (string) config('app.key'));

        return url('/api/v1/video/sandbox/'.$asset->id.'/playlist.m3u8?expires='.$expires.'&signature='.$sig);
    }

    public function status(VideoAsset $asset): string
    {
        return $asset->status ?: 'ready';
    }
}
