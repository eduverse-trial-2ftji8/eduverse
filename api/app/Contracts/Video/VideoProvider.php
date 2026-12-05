<?php

namespace App\Contracts\Video;

use App\Models\VideoAsset;

interface VideoProvider
{
    public function name(): string;

    /**
     * Return a short-lived playback URL for an asset. The caller must have
     * already verified entitlement; this only signs the URL.
     */
    public function signedPlaybackUrl(VideoAsset $asset, int $ttlSeconds = 7200): string;

    public function status(VideoAsset $asset): string;
}
