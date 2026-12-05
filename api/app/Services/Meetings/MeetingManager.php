<?php

namespace App\Services\Meetings;

use InvalidArgumentException;

class MeetingManager
{
    public const PROVIDERS = [
        'sandbox' => FakeMeetingProvider::class,
        'livekit' => FakeMeetingProvider::class,
        'zoom' => ZoomMeetingProvider::class,
        'google_meet' => GoogleMeetProvider::class,
    ];

    public function provider(string $key): MeetingProvider
    {
        $class = self::PROVIDERS[$key] ?? null;

        if (! $class) {
            throw new InvalidArgumentException("Unknown meeting provider [{$key}].");
        }

        return app($class);
    }

    /**
     * Provider catalogue for the teacher UI, including whether each one is
     * ready to use right now.
     */
    public function catalogue(): array
    {
        $labels = [
            'sandbox' => ['label_ar' => 'اجتماع داخلي (تجريبي)', 'label_en' => 'Internal meeting (sandbox)'],
            'zoom' => ['label_ar' => 'Zoom', 'label_en' => 'Zoom'],
            'google_meet' => ['label_ar' => 'Google Meet', 'label_en' => 'Google Meet'],
        ];

        $items = [];

        foreach ($labels as $key => $label) {
            $provider = $this->provider($key);
            $items[] = [
                'key' => $key,
                'label_ar' => $label['label_ar'],
                'label_en' => $label['label_en'],
                'configured' => $provider->isConfigured(),
            ];
        }

        return $items;
    }
}
