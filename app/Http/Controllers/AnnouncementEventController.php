<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\Announcements\AnnouncementStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AnnouncementEventController extends Controller
{
    public function __invoke(Request $request, Announcement $announcement, AnnouncementStats $stats): JsonResponse
    {
        $data = $request->validate([
            'event' => ['required', 'string', 'in:' . implode(',', array_keys((array) config('announcements.events', [])))],
            'center' => ['sometimes', 'boolean'],
        ]);

        $guestKey = null;
        $cookie = null;

        if (! $request->user()) {
            $guestKey = (string) $request->cookie('ann_guest_id', '');
            if ($guestKey === '' || ! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $guestKey)) {
                $guestKey = (string) Str::uuid();
                $cookie = cookie('ann_guest_id', $guestKey, 60 * 24 * 365, '/', null, false, false, false, 'lax');
            }
        }

        $recorded = $stats->record(
            $announcement,
            $data['event'],
            $request->user(),
            $guestKey,
            $request->route()?->getName(),
            (bool) ($data['center'] ?? false)
        );

        $response = response()->json(['ok' => $recorded]);

        return $cookie ? $response->withCookie($cookie) : $response;
    }
}
