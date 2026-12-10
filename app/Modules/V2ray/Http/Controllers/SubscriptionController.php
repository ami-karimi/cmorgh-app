<?php

namespace App\Modules\V2ray\Http\Controllers;

use App\Modules\V2ray\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SubscriptionController extends Controller
{
    public function show(Request $request, string $token, SubscriptionService $service)
    {
        $subscription = $service->resolve($token);
        if (! $subscription) {
            return response('', 404, ['Cache-Control' => 'no-store', 'Content-Type' => 'text/plain; charset=utf-8']);
        }

        $payload = $service->payload($subscription);

        if ($payload['status'] === 200) {
            $service->touch($subscription);
        }

        return response($payload['body'], $payload['status'], array_merge(
            ['Content-Type' => $payload['content_type']],
            $payload['headers']
        ));
    }
}
