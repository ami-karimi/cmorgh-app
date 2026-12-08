<?php

namespace App\Http\Controllers\Mobile;

use App\Contracts\WireGuardInfoProvider;
use App\Http\Controllers\Controller;
use App\Models\Accounts;
use App\Models\Nas;
use App\Models\WireGuardUsers;
use App\Services\Mobile\AccountProtocolResolver;
use App\Services\WireGuard\WireGuardConfigBuilder;
use App\Utility\Tokens;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hands the owner of a WireGuard account their own wg-quick configuration.
 *
 * Security contract:
 *  - the mobile token identifies the account; a caller can only ever read their own peer;
 *  - the account must still be a WireGuard account, enabled, unexpired and within quota;
 *  - the private key is never logged and the response is marked non-cacheable.
 */
class WireGuardConfigController extends Controller
{
    public function __invoke(
        Request $request,
        Tokens $tokens,
        AccountProtocolResolver $resolver,
        WireGuardConfigBuilder $builder,
        WireGuardInfoProvider $info
    ): JsonResponse {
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

        if ($resolver->typeFor($account) !== AccountProtocolResolver::TYPE_WIREGUARD) {
            return $this->fail('این حساب از نوع WireGuard نیست.', 403);
        }

        if ($account->expire_date !== null && $account->expire_date->isPast()) {
            return $this->fail('اشتراک شما منقضی شده است.', 403);
        }

        $group = $account->group;
        if ($group && $group->group_type === 'volume' && $account->usage >= $account->max_usage) {
            return $this->fail('حجم اشتراک شما به پایان رسیده است.', 403);
        }

        $peer = WireGuardUsers::where('user_id', $account->id)
            ->where('is_enabled', 1)
            ->latest('id')
            ->first();

        if (! $peer || blank($peer->client_private_key) || blank($peer->user_ip)) {
            return $this->fail('کانفیگ WireGuard برای این حساب آماده نیست؛ با پشتیبانی تماس بگیرید.', 409);
        }

        $server = Nas::find($peer->server_id);
        if (! $server) {
            return $this->fail('سرور این حساب در دسترس نیست.', 404);
        }

        try {
            $interface = $info->interfaceInfoFor((int) $server->id);
        } catch (Throwable $error) {
            // Never leak server internals to the client; the operator sees the log.
            Log::warning('wireguard-config: interface unavailable', [
                'account_id' => $account->id,
                'server_id' => $server->id,
                'error' => $error->getMessage(),
            ]);

            return $this->fail('ارتباط با سرور WireGuard برقرار نشد؛ کمی بعد تلاش کنید.', 503);
        }

        $config = $builder->render([
            'private_key' => (string) $peer->client_private_key,
            'address' => $peer->user_ip . '/32',
            'dns' => '8.8.8.8',
            'server_public_key' => $interface['public_key'],
            'endpoint_host' => (string) $server->l2tp_address,
            'endpoint_port' => $interface['listen_port'],
            'allowed_ips' => '0.0.0.0/0',
            'keepalive' => 10,
        ]);

        Log::info('wireguard-config served', [
            'account_id' => $account->id,
            'peer_id' => $peer->id,
            'server_id' => $server->id,
        ]);

        return response()->json([
            'status' => true,
            'result' => [
                'config' => $config,
                'address' => $peer->user_ip,
                'endpoint' => $server->l2tp_address . ':' . $interface['listen_port'],
                'server_name' => $server->name,
                'account_type' => AccountProtocolResolver::TYPE_WIREGUARD,
            ],
        ])->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }

    private function fail(string $message, int $status): JsonResponse
    {
        return response()->json(['status' => false, 'result' => ['message' => $message]], $status);
    }
}
