<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Accounts;
use App\Modules\V2ray\Models\XuiSubscription;
use App\Services\Mobile\AccountProtocolResolver;
use App\Utility\Tokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns the owner's V2Ray subscription URL to the mobile app.
 *
 * Same contract as WireGuardConfigController: the token identifies the
 * account, only the owner can read it, the service must be enabled and valid,
 * and no panel address or credential is ever exposed.
 */
class V2raySubscriptionController extends Controller
{
    public function __invoke(Request $request, Tokens $tokens, AccountProtocolResolver $resolver): JsonResponse
    {
        $token = $tokens->checkToken((string) $request->input('token'));

        if (! $token) {
            return $this->fail('نشست شما منقضی شده است؛ دوباره وارد شوید.', 401);
        }

        $account = Accounts::find($token->user_id);
        if (! $account) {
            return $this->fail('حساب کاربری یافت نشد.', 404);
        }

        if (! $account->is_enabled) {
            return $this->fail('اکانت شما غیرفعال است.', 403);
        }

        if ($resolver->typeFor($account) !== AccountProtocolResolver::TYPE_V2RAY) {
            return $this->fail('این حساب از نوع V2Ray نیست.', 403);
        }

        if ($account->expire_date !== null && $account->expire_date->isPast()) {
            return $this->fail('اشتراک شما منقضی شده است.', 403);
        }

        if ((int) $account->max_usage > 0 && (int) $account->usage >= (int) $account->max_usage) {
            return $this->fail('حجم اشتراک شما به پایان رسیده است.', 403);
        }

        $mapping = $account->v2rayClient;
        if (! $mapping || $mapping->sync_state !== 'active') {
            return $this->fail('سرویس V2Ray شما هنوز آماده نیست؛ با پشتیبانی تماس بگیرید.', 409);
        }

        if (! $mapping->remote_enable) {
            return $this->fail('سرویس V2Ray شما توسط پشتیبانی غیرفعال شده است.', 403);
        }

        if (! $mapping->server || ! $mapping->server->is_enabled) {
            return $this->fail('سرور سرویس V2Ray شما در دسترس نیست؛ با پشتیبانی تماس بگیرید.', 409);
        }

        $subscription = $account->v2raySubscription;
        if ($subscription) {
            // A revoked link must stay revoked: re-issuing it here silently undid an admin action.
            if (! $subscription->enabled || $subscription->revoked_at !== null) {
                return $this->fail('لینک اشتراک شما غیرفعال شده است؛ با پشتیبانی تماس بگیرید.', 403);
            }
        } else {
            $subscription = XuiSubscription::issue($account, null);
        }

        $remaining = (int) $account->max_usage > 0
            ? max(0, (int) $account->max_usage - (int) $account->usage)
            : null;

        return response()->json([
            'status' => true,
            'result' => [
                'subscription_url' => $subscription->url(),
                'status_url' => $subscription->statusUrl(),
                'protocol' => strtoupper((string) $mapping->protocol),
                'server' => $mapping->server?->name,
                'expire_date' => $account->expire_date?->toIso8601String(),
                'usage' => (int) $account->usage,
                'upload' => (int) $mapping->totalUp(),
                'download' => (int) $mapping->totalDown(),
                'total' => (int) $account->max_usage,
                'remaining' => $remaining,
                'days_left' => $account->expire_date ? max(0, (int) ceil(now()->diffInSeconds($account->expire_date, false) / 86400)) : null,
            ],
        ])->header('Cache-Control', 'no-store, no-cache');
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['status' => false, 'result' => ['message' => $message]], $status);
    }
}