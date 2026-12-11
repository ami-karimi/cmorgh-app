<x-announcements.popup />
@php
    $announcementRuntime = [
        'token' => csrf_token(),
        'guestCookie' => \App\Services\Announcements\AnnouncementStateStore::GUEST_COOKIE,
        'guestIdCookie' => 'ann_guest_id',
        'centerUrl' => auth()->check() ? route('announcements.center') : null,
        'authenticated' => auth()->check(),
    ];
@endphp
<script type="application/json" id="ann-runtime">@json($announcementRuntime)</script>
