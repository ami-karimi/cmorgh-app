<?php

namespace App\Modules\V2ray\Services;

use App\Models\Accounts;
use App\Models\Group;
use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Integration\XuiResult;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiSubscription;
use App\Modules\V2ray\Support\ClientIdentity;
use App\Modules\V2ray\Support\Units;
use RuntimeException;

/**
 * Every remote side-effect of a V2Ray sale goes through this class:
 * create, renew, enable/disable, reset and delete. The Arta account row stays
 * the commercial source of truth; xui_clients holds the technical mapping.
 */
class Provisioner
{
    public function provision(Accounts $account, ?Group $group = null, ?XuiInbound $inbound = null): XuiResult
    {
        $group = $group ?: $account->group;
        if (! $group) {
            throw new RuntimeException('پلن سرویس یافت نشد.');
        }

        $existing = XuiClient::where('account_id', $account->id)->first();
        if ($existing && $existing->sync_state === 'active') {
            return XuiResult::ok(['client' => $existing, 'already' => true]);
        }

        $inbound = $inbound ?: PlanCatalog::choose($group);
        if (! $inbound) {
            $saleable = XuiInbound::query()->where('enable', true)->where('is_saleable', true)->count();

            $hint = $saleable > 0
                ? ' (' . $saleable . ' Inbound قابل فروش موجود است؛ از «V2Ray → پلن‌های V2Ray» آن را به این پلن متصل کنید.)'
                : ' (هیچ Inbound قابل فروشی ثبت نشده است؛ ابتدا در «سرورهای 3x-ui» اتصال را تست و Inboundها را دریافت و «قابل فروش» کنید.)';

            throw new RuntimeException('برای پلن «' . $group->name . '» هیچ Inbound قابل فروشی تنظیم نشده است.' . $hint);
        }

        $server = $inbound->server;
        if (! $server || ! $server->is_enabled) {
            throw new RuntimeException('سرور انتخاب‌شده برای این سرویس فعال نیست.');
        }

        $settings = PlanCatalog::settingsFor($group);

        $email = $existing?->email ?: ClientIdentity::email($account);
        $uuid = $existing?->client_uuid ?: ClientIdentity::uuid($account);
        $password = $existing?->password ?: ClientIdentity::password();
        $subId = $existing?->sub_id ?: ClientIdentity::subId();

        $payload = [
            'email' => $email,
            'id' => $uuid,
            'password' => $password,
            'subId' => $subId,
            'totalGB' => Units::nonNegative((int) $account->max_usage),
            'expiryTime' => Units::expiryMs($account->expire_date),
            'enable' => true,
            'limitIp' => (int) $settings->limit_ip,
            'flow' => (string) ($settings->flow ?? ''),
            'comment' => 'arta:' . $account->id,
        ];

        $client = new XuiPanelClient($server);
        $result = $client->createClient((int) $inbound->remote_id, $payload);

        if (! $result->ok) {
            // A previous attempt may have committed before a timeout: adopt it
            // instead of failing the sale, the identity is deterministic.
            $probe = $client->client($email);
            if (! ($probe->ok && is_array($probe->data['client'] ?? null))) {
                throw new RuntimeException('ایجاد کلاینت در پنل 3x-ui ناموفق بود: ' . $result->message);
            }
            $result = XuiResult::ok($probe->data);
        }

        // When the identity is rebuilt on a different panel its counters start
        // at zero, so carry the already reported traffic to keep usage monotonic.
        $carriedUp = (int) ($existing->carried_up ?? 0);
        $carriedDown = (int) ($existing->carried_down ?? 0);
        if ($existing && (int) $existing->xui_server_id !== (int) $server->id) {
            $carriedUp += $existing->totalUp();
            $carriedDown += $existing->totalDown();
        }

        $mapping = XuiClient::updateOrCreate(
            ['account_id' => $account->id],
            [
                'xui_server_id' => $server->id,
                'xui_inbound_id' => $inbound->id,
                'email' => $email,
                'client_uuid' => $uuid,
                'password' => $password,
                'sub_id' => $subId,
                'protocol' => (string) $inbound->protocol,
                'flow' => (string) ($settings->flow ?? ''),
                'limit_ip' => (int) $settings->limit_ip,
                'sync_state' => 'active',
                'sync_error' => null,
                'remote_enable' => true,
                'carried_up' => $carriedUp,
                'carried_down' => $carriedDown,
                'provisioned_at' => now(),
                'last_synced_at' => now(),
            ]
        );

        $subscription = XuiSubscription::issue($account, auth()->id());

        $account->forceFill([
            'uuid_v2ray' => $uuid,
            'v2ray_id' => (int) $inbound->remote_id,
            'v2ray_location' => $server->id,
            'v2ray_u_id' => $mapping->id,
            'protocol_v2ray' => (string) $inbound->protocol,
            'port_v2ray' => (string) $inbound->port,
            'remark_v2ray' => (string) $inbound->remark,
        ])->save();

        $server->forgetCapacityCache();

        return XuiResult::ok([
            'client' => $mapping,
            'inbound' => $inbound,
            'server' => $server,
            'subscription' => $subscription->url(),
        ], 'سرویس V2Ray با موفقیت روی پنل ساخته شد.');
    }

    /** Push the plan's volume/expiry to the panel (renewal). */
    public function applyPlan(Accounts $account, ?Group $group = null): XuiResult
    {
        $group = $group ?: $account->group;
        $mapping = XuiClient::where('account_id', $account->id)->first();

        if (! $mapping || $mapping->sync_state !== 'active') {
            return $this->provision($account, $group);
        }

        $result = (new XuiPanelClient($mapping->server))->updateClient($mapping->email, [
            'totalGB' => Units::nonNegative((int) $account->max_usage),
            'expiryTime' => Units::expiryMs($account->expire_date),
            'enable' => true,
        ]);

        if ($result->ok) {
            $mapping->forceFill(['remote_enable' => true, 'last_synced_at' => now()])->save();
        } else {
            $mapping->forceFill(['sync_state' => 'error', 'sync_error' => mb_substr($result->message, 0, 1000)])->save();
        }

        return $result;
    }

    public function setEnabled(Accounts $account, bool $enabled): XuiResult
    {
        $mapping = XuiClient::where('account_id', $account->id)->first();
        if (! $mapping) {
            return XuiResult::fail('این سرویس هنوز روی هیچ پنلی ساخته نشده است.');
        }

        $result = (new XuiPanelClient($mapping->server))->updateClient($mapping->email, ['enable' => $enabled]);
        if ($result->ok) {
            $mapping->forceFill(['remote_enable' => $enabled, 'last_synced_at' => now()])->save();
        }

        return $result;
    }

    public function resetUsage(Accounts $account): XuiResult
    {
        $mapping = XuiClient::where('account_id', $account->id)->first();
        if (! $mapping) {
            return XuiResult::fail('این سرویس هنوز روی هیچ پنلی ساخته نشده است.');
        }

        return (new XuiPanelClient($mapping->server))->resetTraffic($mapping->email);
    }

    public function delete(Accounts $account): XuiResult
    {
        $mapping = XuiClient::where('account_id', $account->id)->first();
        if (! $mapping) {
            return XuiResult::ok(null, 'سرویس روی پنل وجود ندارد.');
        }

        $result = (new XuiPanelClient($mapping->server))->deleteClient($mapping->email);
        if ($result->ok) {
            $mapping->forceFill(['sync_state' => 'deleted', 'remote_enable' => false])->save();
            XuiSubscription::where('account_id', $account->id)->update(['enabled' => false, 'revoked_at' => now()]);
        }

        return $result;
    }

    /**
     * Move an active client to another allowed inbound/server of the same
     * plan with a compensating rollback: the new client is created first,
     * then the old one is deleted, and if that deletion fails the new client
     * is removed so the account stays on its previous server.
     */
    public function migrate(Accounts $account, XuiInbound $inbound): XuiResult
    {
        $group = $account->group;
        if (! $group) {
            return XuiResult::fail('پلن سرویس یافت نشد.');
        }

        if (! PlanCatalog::allowedInbounds($group)->contains('id', $inbound->id)) {
            return XuiResult::fail('Inbound انتخاب‌شده برای این پلن V2Ray مجاز نیست.');
        }

        $mapping = XuiClient::where('account_id', $account->id)->first();
        if (! $mapping || $mapping->sync_state !== 'active') {
            return XuiResult::fail('این سرویس روی پنل فعال نیست و امکان تغییر سرور ندارد.');
        }

        if ((int) $mapping->xui_inbound_id === (int) $inbound->id) {
            return XuiResult::fail('کلاینت هم‌اکنون روی همین سرور/Inbound قرار دارد.');
        }

        $oldServer = $mapping->server;
        $server = $inbound->server;

        if (! $oldServer || ! $server) {
            return XuiResult::fail('سرور فعلی یا مقصد کلاینت یافت نشد.');
        }

        if (! $server->is_enabled || ! $server->is_saleable) {
            return XuiResult::fail('سرور مقصد فعال یا قابل فروش نیست.');
        }

        $settings = PlanCatalog::settingsFor($group);

        $payload = [
            'email' => $mapping->email,
            'id' => $mapping->client_uuid ?: ClientIdentity::uuid($account),
            'password' => $mapping->password ?: ClientIdentity::password(),
            'subId' => $mapping->sub_id,
            'totalGB' => Units::nonNegative((int) $account->max_usage),
            'expiryTime' => Units::expiryMs($account->expire_date),
            'enable' => true,
            'limitIp' => (int) $settings->limit_ip,
            'flow' => (string) ($settings->flow ?? ''),
            'comment' => 'arta:' . $account->id,
        ];

        $targetClient = new XuiPanelClient($server);
        $created = $targetClient->createClient((int) $inbound->remote_id, $payload);

        if (! $created->ok) {
            // The identity is deterministic; adopt an existing client if the
            // request timed out after the panel had already created it.
            $probe = $targetClient->client($mapping->email);
            if (! ($probe->ok && is_array($probe->data['client'] ?? null))) {
                return XuiResult::fail('ایجاد کلاینت روی سرور مقصد ناموفق بود: ' . $created->message);
            }
        }

        $deleted = (new XuiPanelClient($oldServer))->deleteClient($mapping->email);
        if (! $deleted->ok) {
            try {
                $targetClient->deleteClient($mapping->email);
            } catch (\Throwable) {
            }

            return XuiResult::fail('حذف کلاینت از سرور قبلی ناموفق بود؛ تغییر سرور لغو شد: ' . $deleted->message);
        }

        $mapping->forceFill([
            'xui_server_id' => $server->id,
            'xui_inbound_id' => $inbound->id,
            'protocol' => (string) $inbound->protocol,
            'flow' => (string) ($settings->flow ?? ''),
            'limit_ip' => (int) $settings->limit_ip,
            'carried_up' => $mapping->totalUp(),
            'carried_down' => $mapping->totalDown(),
            'last_up' => 0,
            'last_down' => 0,
            'remote_enable' => true,
            'sync_state' => 'active',
            'sync_error' => null,
            'last_synced_at' => now(),
        ])->save();

        $account->forceFill([
            'uuid_v2ray' => $mapping->client_uuid,
            'v2ray_id' => (int) $inbound->remote_id,
            'v2ray_location' => $server->id,
            'v2ray_u_id' => $mapping->id,
            'protocol_v2ray' => (string) $inbound->protocol,
            'port_v2ray' => (string) $inbound->port,
            'remark_v2ray' => (string) $inbound->remark,
        ])->save();

        $oldServer->forgetCapacityCache();
        $server->forgetCapacityCache();
        $mapping->refresh();

        return XuiResult::ok([
            'client' => $mapping,
            'inbound' => $inbound,
            'server' => $server,
        ], 'سرویس V2Ray با موفقیت به سرور مقصد منتقل شد.');
    }

    /** Pull counters and enabled state from the panel into the mapping/account. */
    public function refresh(XuiClient $mapping): XuiResult
    {
        $result = (new XuiPanelClient($mapping->server))->traffic($mapping->email);

        if (! $result->ok) {
            $mapping->forceFill(['sync_error' => mb_substr($result->message, 0, 1000), 'last_synced_at' => now()])->save();

            return $result;
        }

        $traffic = is_array($result->data) ? $result->data : [];
        $up = (int) ($traffic['up'] ?? 0);
        $down = (int) ($traffic['down'] ?? 0);
        $lastOnline = (int) ($traffic['lastOnline'] ?? 0);

        $mapping->forceFill([
            'last_up' => $up,
            'last_down' => $down,
            'last_online_at' => Units::expiryFromMs($lastOnline),
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();

        $account = $mapping->account;
        if ($account) {
            $account->forceFill([
                'usage' => $up + $down,
                'upload_usage' => $up,
                'download_usage' => $down,
            ])->save();
        }

        return $result;
    }

    public function serverFor(Accounts $account): ?XuiServer
    {
        return XuiClient::where('account_id', $account->id)->first()?->server;
    }
}
