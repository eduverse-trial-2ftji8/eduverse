<?php

namespace App\Services\Video;

use App\Contracts\Video\VideoProvider;
use App\Models\VideoAsset;
use App\Services\Payments\GatewayNotConfiguredException;

/**
 * Mux adapter. Mux signs playback tokens as RS256 JWTs with the signing key
 * created in the Mux dashboard (MUX_SIGNING_KEY_ID + private key). Without
 * those, every call fails loudly.
 */
class MuxProvider implements VideoProvider
{
    public function name(): string
    {
        return 'mux';
    }

    public function signedPlaybackUrl(VideoAsset $asset, int $ttlSeconds = 7200): string
    {
        $keyId = (string) config('eduverse.video.providers.mux.signing_key_id');
        $privateKey = (string) config('eduverse.video.providers.mux.signing_private_key');

        if ($keyId === '' || $privateKey === '') {
            throw new GatewayNotConfiguredException('Mux is not configured: missing signing key.');
        }

        $playbackId = $asset->provider_id;
        $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $keyId];
        $payload = [
            'sub' => $playbackId,
            'aud' => 'v',
            'exp' => time() + $ttlSeconds,
            'iat' => time(),
        ];

        $segments = [
            $this->b64(json_encode($header)),
            $this->b64(json_encode($payload)),
        ];
        $signingInput = implode('.', $segments);

        openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        $segments[] = $this->b64($signature);

        return 'https://stream.mux.com/'.$playbackId.'.m3u8?token='.implode('.', $segments);
    }

    public function status(VideoAsset $asset): string
    {
        return $asset->status;
    }

    protected function b64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
