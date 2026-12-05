<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VideoAsset;
use App\Services\Video\VideoService;
use Illuminate\Http\Request;

class VideoController extends Controller
{
    public function __construct(protected VideoService $video) {}

    public function playback(Request $request, VideoAsset $asset)
    {
        return response()->json($this->video->issuePlayback($request->user(), $asset));
    }

    /**
     * Development placeholder stream target for the sandbox provider.
     */
    public function sandbox(Request $request, int $asset)
    {
        abort_if(app()->environment('production'), 404);

        $expires = (int) $request->query('expires', 0);
        $signature = (string) $request->query('signature', '');
        $expected = hash_hmac('sha256', $asset.'|'.$expires, (string) config('app.key'));

        if (! hash_equals($expected, $signature) || $expires < time()) {
            return response()->json(['message' => 'Playback link invalid or expired.'], 403);
        }

        return response('#EXTM3U
# EDUVERSE sandbox stream placeholder
#EXT-X-VERSION:3
#EXT-X-TARGETDURATION:10
#EXTINF:10.0,
sandbox-segment-0.ts
#EXT-X-ENDLIST
', 200, ['Content-Type' => 'application/vnd.apple.mpegurl']);
    }
}
