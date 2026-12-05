<?php

namespace App\Services\Video;

use App\Contracts\Video\VideoProvider;
use App\Models\VideoAsset;
use App\Services\Payments\GatewayNotConfiguredException;

/**
 * Bunny Stream adapter with token authentication.
 * Signed URL = CDN host + /{videoId}/playlist.m3u8?token={sha256(tokenKey + path + expires)}&expires={ts}
 */
class BunnyStreamProvider implements VideoProvider
{
    public function name(): string
    {
        return 'bunny';
    }

    protected function config(string $key): string
    {
        $value = (string) config('eduverse.video.providers.bunny.'.$key);

        if ($value === '') {
            throw new GatewayNotConfiguredException('Bunny Stream is not configured: missing '.$key);
        }

        return $value;
    }

    public function signedPlaybackUrl(VideoAsset $asset, int $ttlSeconds = 7200): string
    {
        $host = rtrim($this->config('cdn_host'), '/');
        $path = '/'.$asset->provider_id.'/playlist.m3u8';
        $expires = time() + $ttlSeconds;
        $token = hash('sha256', $this->config('token_key').$path.$expires);

        return $host.$path.'?token='.$token.'&expires='.$expires;
    }

    public function status(VideoAsset $asset): string
    {
        return $asset->status;
    }
}
