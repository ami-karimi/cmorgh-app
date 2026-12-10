<?php

namespace App\Livewire\Admin\V2ray;

use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('سرورهای V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class ServerManager extends Component
{
    public $serverId = null;

    public $isFormOpen = false;

    public $name = '';

    public $base_url = '';

    public $panel_path = '';

    public $auth_mode = 'session';

    public $username = '';

    public $password = '';

    public $api_token = '';

    public $region = '';

    public $note = '';

    public $verify_tls = true;

    public $is_enabled = true;

    public $is_saleable = true;

    public $capacity = 0;

    public $priority = 100;

    public $timeout = 8;

    public $testingId = null;

    public array $testResults = [];

    public function mount(): void
    {
        Gate::authorize('v2ray.servers.manage');
    }

    public function openForm(): void
    {
        $this->resetForm();
        $this->isFormOpen = true;
    }

    public function resetForm(): void
    {
        $this->serverId = null;
        $this->name = '';
        $this->base_url = '';
        $this->panel_path = '';
        $this->auth_mode = 'session';
        $this->username = '';
        $this->password = '';
        $this->api_token = '';
        $this->region = '';
        $this->note = '';
        $this->verify_tls = true;
        $this->is_enabled = true;
        $this->is_saleable = true;
        $this->capacity = 0;
        $this->priority = 100;
        $this->timeout = 8;
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        $server = XuiServer::findOrFail($id);

        $this->serverId = $server->id;
        $this->name = (string) $server->name;
        $this->base_url = (string) $server->base_url;
        $this->panel_path = (string) ($server->panel_path ?? '');
        $this->auth_mode = (string) $server->auth_mode;
        $this->username = (string) ($server->username ?? '');
        $this->password = '';
        $this->api_token = '';
        $this->region = (string) ($server->region ?? '');
        $this->note = (string) ($server->note ?? '');
        $this->verify_tls = (bool) $server->verify_tls;
        $this->is_enabled = (bool) $server->is_enabled;
        $this->is_saleable = (bool) $server->is_saleable;
        $this->capacity = (int) $server->capacity;
        $this->priority = (int) $server->priority;
        $this->timeout = (int) ($server->timeout ?: 8);
        $this->isFormOpen = true;
        $this->resetValidation();
    }

    protected function rules(): array
    {
        $rules = [
            'name' => 'required|string|max:100',
            'base_url' => 'required|string|max:255',
            'panel_path' => 'nullable|string|max:100',
            'auth_mode' => 'required|in:session,token',
            'verify_tls' => 'boolean',
            'is_enabled' => 'boolean',
            'is_saleable' => 'boolean',
            'capacity' => 'integer|min:0|max:1000000',
            'priority' => 'integer|min:0|max:9999',
            'timeout' => 'integer|min:3|max:60',
            'region' => 'nullable|string|max:64',
            'note' => 'nullable|string|max:2000',
        ];

        if ($this->auth_mode === 'token') {
            $rules['api_token'] = ($this->serverId ? 'nullable' : 'required') . '|string|max:512';
        } else {
            $rules['username'] = ($this->serverId ? 'nullable' : 'required') . '|string|max:100';
            $rules['password'] = ($this->serverId ? 'nullable' : 'required') . '|string|max:255';
        }

        return $rules;
    }

    public function save(): void
    {
        Gate::authorize('v2ray.servers.manage');
        $this->validate();

        $baseUrl = rtrim($this->normalizeUrl((string) $this->base_url), '/');
        if (! filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            $this->addError('base_url', 'آدرس پنل معتبر نیست. نمونه: https://panel.example.com:2053');

            return;
        }

        $server = $this->serverId ? XuiServer::findOrFail($this->serverId) : new XuiServer();

        $attributes = [
            'name' => trim((string) $this->name),
            'base_url' => $baseUrl,
            'panel_path' => trim((string) $this->panel_path, '/'),
            'auth_mode' => $this->auth_mode,
            'verify_tls' => (bool) $this->verify_tls,
            'is_enabled' => (bool) $this->is_enabled,
            'is_saleable' => (bool) $this->is_saleable,
            'capacity' => max(0, (int) $this->capacity),
            'priority' => max(0, (int) $this->priority),
            'timeout' => max(3, (int) $this->timeout),
            'region' => $this->region !== '' ? $this->region : null,
            'note' => $this->note !== '' ? $this->note : null,
        ];

        // Credentials are only overwritten when the operator typed new ones,
        // so editing a server never requires re-entering its password.
        if ($this->auth_mode === 'token') {
            if ($this->api_token !== '') {
                $attributes['api_token'] = $this->api_token;
            }
        } else {
            if ($this->username !== '') {
                $attributes['username'] = $this->username;
            }
            if ($this->password !== '') {
                $attributes['password'] = $this->password;
            }
        }

        $server->fill($attributes);
        $isNew = ! $server->exists;
        $server->save();

        $this->dispatch('toast', type: 'success', message: $isNew ? 'سرور V2Ray ثبت شد. برای اطمینان، اتصال را تست کنید.' : 'تغییرات سرور ذخیره شد.');
        $this->isFormOpen = false;
        $this->resetForm();
    }

    public function testConnection(int $id): void
    {
        Gate::authorize('v2ray.servers.manage');
        $server = XuiServer::findOrFail($id);
        $this->testingId = $id;

        $result = (new XuiPanelClient($server))->test();
        $server->refresh();

        $this->testResults[$id] = [
            'ok' => $result->ok,
            'message' => $result->message,
            'version' => (string) ($server->version ?? ''),
            'legacy' => ! (bool) (($server->capabilities ?? [])['clients_api'] ?? false),
            'at' => now()->format('H:i:s'),
        ];

        $this->testingId = null;
        $this->dispatch('toast', type: $result->ok ? 'success' : 'error', message: $result->message);
    }

    public function toggleEnabled(int $id): void
    {
        Gate::authorize('v2ray.servers.manage');
        $server = XuiServer::findOrFail($id);
        $server->is_enabled = ! $server->is_enabled;
        $server->save();

        $this->dispatch('toast', type: 'success', message: $server->is_enabled ? 'سرور فعال شد.' : 'سرور غیرفعال شد.');
    }

    public function delete(int $id): void
    {
        Gate::authorize('v2ray.servers.manage');
        $server = XuiServer::findOrFail($id);

        if ($server->clients()->exists()) {
            $this->dispatch('toast', type: 'error', message: 'این سرور سرویس فعال دارد و قابل حذف نیست. ابتدا سرویس‌ها را منتقل یا حذف کنید.');

            return;
        }

        $server->delete();
        $this->dispatch('toast', type: 'success', message: 'سرور حذف شد.');
    }

    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && ! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }

        return $url;
    }

    public function render()
    {
        $servers = XuiServer::query()
            ->withCount(['clients as clients_count' => fn ($q) => $q->whereIn('sync_state', ['active', 'pending'])])
            ->withCount('inbounds')
            ->orderBy('priority')
            ->orderBy('name')
            ->get();

        return view('livewire.admin.v2ray.server-manager', [
            'servers' => $servers,
        ]);
    }
}
