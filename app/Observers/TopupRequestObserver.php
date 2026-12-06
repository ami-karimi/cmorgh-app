<?php

namespace App\Observers;

use App\Events\TopupRequestStatusChanged;
use App\Models\TopupRequest;

class TopupRequestObserver
{
    public function updated(TopupRequest $request): void
    {
        if (! $request->wasChanged('status')) {
            return;
        }

        $old = (string) $request->getOriginal('status');
        $new = (string) $request->status;

        if ($old === '' || $old === $new) {
            return;
        }

        event(new TopupRequestStatusChanged($request, $old, $new));
    }
}
