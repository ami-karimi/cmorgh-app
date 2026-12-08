<?php

namespace App\Livewire\Admin\Radius;

use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\ChargeRole;
use App\Models\Group;
use App\Models\Nas;
use App\Models\Radacct;
use App\Models\RadPostAuth;
use App\Services\Radius\RadiusAdminClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class RadiusCenter extends Component
{
    use WithPagination;

    public string $section = 'overview';
    public array $status = [];
    public ?string $statusError = null;

    public string $search = '';
    public string $nasFilter = '';
    public string $replyFilter = '';
    public string $eventFilter = '';
    public int $perPage = 25;

    public string $invalidateUsername = '';

    protected array $sections = [
        'overview', 'sessions', 'authentication', 'accounting', 'nas', 'policies',
        'multilogin', 'infrastructure', 'performance', 'cache', 'workers', 'health',
        'configuration', 'audit',
    ];

    public function mount(): void
    {
        Gate::authorize('radius.view');

        $this->section = $this->resolveSection();
        $this->loadStatus();
    }

    protected function resolveSection(): string
    {
        $name = request()->route()?->getName() ?? 'admin.radius.overview';

        return match ($name) {
            'admin.radius.sessions' => 'sessions',
            'admin.radius.authentication' => 'authentication',
            'admin.radius.accounting' => 'accounting',
            'admin.radius.nas' => 'nas',
            'admin.radius.policies' => 'policies',
            'admin.radius.multilogin' => 'multilogin',
            'admin.radius.infrastructure' => 'infrastructure',
            'admin.radius.performance' => 'performance',
            'admin.radius.cache' => 'cache',
            'admin.radius.workers' => 'workers',
            'admin.radius.health' => 'health',
            'admin.radius.configuration' => 'configuration',
            'admin.radius.audit' => 'audit',
            default => 'overview',
        };
    }

    public function loadStatus(): void
    {
        try {
            $this->status = app(RadiusAdminClient::class)->status();
            $this->statusError = null;
        } catch (Throwable $e) {
            $this->status = [];
            $this->statusError = $e->getMessage();
        }
    }

    public function refresh(): void
    {
        $this->loadStatus();
        $this->dispatch('radius-refreshed');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingNasFilter(): void
    {
        $this->resetPage();
    }

    public function updatingReplyFilter(): void
    {
        $this->resetPage();
    }

    public function updatingEventFilter(): void
    {
        $this->resetPage();
    }

    public function invalidateUser(): void
    {
        Gate::authorize('radius.manage');
        $this->validate(['invalidateUsername' => 'required|string|max:64']);

        try {
            $result = app(RadiusAdminClient::class)->invalidate(['users' => [$this->invalidateUsername]]);
            $this->audit('radius.cache.invalidate_user', ['username' => $this->invalidateUsername], $result);
            session()->flash('radius_message', 'Cache کاربر ' . $this->invalidateUsername . ' پاک شد.');
            $this->invalidateUsername = '';
            $this->loadStatus();
        } catch (Throwable $e) {
            session()->flash('radius_error', 'خطا در پاک‌سازی Cache: ' . $e->getMessage());
        }
    }

    public function invalidateAll(): void
    {
        Gate::authorize('radius.manage');

        try {
            $result = app(RadiusAdminClient::class)->invalidate(['all' => true, 'nas' => true]);
            $this->audit('radius.cache.invalidate_all', [], $result);
            session()->flash('radius_message', 'Cache کاربران و NAS پاک‌سازی شد.');
            $this->loadStatus();
        } catch (Throwable $e) {
            session()->flash('radius_error', 'خطا در پاک‌سازی Cache: ' . $e->getMessage());
        }
    }

    public function reloadNas(): void
    {
        Gate::authorize('radius.manage');

        try {
            $result = app(RadiusAdminClient::class)->reload();
            $this->audit('radius.nas.reload', [], $result);
            session()->flash('radius_message', 'NAS Cache با موفقیت Reload شد.');
            $this->loadStatus();
        } catch (Throwable $e) {
            session()->flash('radius_error', 'خطا در Reload NAS: ' . $e->getMessage());
        }
    }

    public function clearResponseCache(): void
    {
        Gate::authorize('radius.manage');

        try {
            $result = app(RadiusAdminClient::class)->clearCache('response');
            $this->audit('radius.cache.clear_response', [], $result);
            session()->flash('radius_message', 'Response Cache پاک‌سازی شد.');
            $this->loadStatus();
        } catch (Throwable $e) {
            session()->flash('radius_error', 'خطا در پاک‌سازی Response Cache: ' . $e->getMessage());
        }
    }

    protected function audit(string $action, array $old, array $new): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'entity' => 'radius',
            'entity_id' => null,
            'old_value' => $old,
            'new_value' => $new,
            'ip' => request()->ip(),
        ]);
    }

    public function render()
    {
        $payload = ['status' => $this->status, 'statusError' => $this->statusError];

        switch ($this->section) {
            case 'sessions':
                $payload['sessions'] = $this->sessionsQuery()->paginate($this->perPage);
                $payload['nasOptions'] = Nas::orderBy('name')->get(['id', 'name', 'ipaddress']);
                break;

            case 'authentication':
                $payload['logs'] = $this->authLogsQuery()->paginate($this->perPage);
                $payload['nasOptions'] = Nas::orderBy('name')->get(['id', 'name', 'ipaddress']);
                break;

            case 'accounting':
                $payload['eventTable'] = Schema::hasTable('radacct_event');
                $payload['events'] = $this->accountingQuery()->paginate($this->perPage);
                break;

            case 'nas':
                $payload['nas'] = $this->nasRows();
                break;

            case 'policies':
                $payload['groups'] = Group::orderBy('name')->paginate(20);
                $payload['rules'] = ChargeRole::orderBy('charge_id')->orderBy('start_at')->get()->groupBy('charge_id');
                $payload['accountCounts'] = Accounts::select('group_id', DB::raw('COUNT(*) as total'))->groupBy('group_id')->pluck('total', 'group_id');
                break;

            case 'multilogin':
                $payload['rows'] = $this->multiLoginRows();
                $payload['limits'] = Accounts::whereIn('username', collect($payload['rows']->items())->pluck('username'))
                    ->pluck('multi_login', 'username');
                break;

            case 'infrastructure':
            case 'performance':
            case 'cache':
            case 'workers':
            case 'health':
            case 'configuration':
                $payload['counts'] = $this->counters();
                break;

            case 'audit':
                $payload['logs'] = AuditLog::with('user:id,name')
                    ->when($this->search !== '', fn ($q) => $q->where('action', 'like', '%' . $this->search . '%'))
                    ->latest()
                    ->paginate($this->perPage);
                break;

            default:
                $payload['counters'] = $this->counters();
                $payload['recentAuth'] = RadPostAuth::orderByDesc('id')->limit(8)->get(['id', 'username', 'reply', 'message', 'created_at']);
                $payload['recentSessions'] = Radacct::whereNull('acctstoptime')->orderByDesc('acctstarttime')->limit(8)->get();
                $payload['nasOptions'] = Nas::orderBy('name')->get(['id', 'name', 'ipaddress']);
                $payload['authSeries'] = RadPostAuth::query()
                    ->where('created_at', '>=', now()->subHours(12))
                    ->selectRaw("DATE_FORMAT(created_at, '%Y-%m-%d %H:00') as bucket, SUM(CASE WHEN reply = 'Access-Accept' THEN 1 ELSE 0 END) as accepted, SUM(CASE WHEN reply = 'Access-Reject' THEN 1 ELSE 0 END) as rejected")
                    ->groupBy('bucket')
                    ->orderBy('bucket')
                    ->get()
                    ->map(fn ($row) => ['bucket' => $row->bucket, 'accepted' => (int) $row->accepted, 'rejected' => (int) $row->rejected])
                    ->values()
                    ->all();
                break;
        }

        return view('livewire.admin.radius.center', $payload)
            ->layout('layouts.admin')
            ->title('مرکز مدیریت RADIUS');
    }

    protected function sessionsQuery()
    {
        return Radacct::query()
            ->whereNull('acctstoptime')
            ->select(['radacctid', 'username', 'nasipaddress', 'acctsessionid', 'acctstarttime', 'acctupdatetime', 'acctinputoctets', 'acctoutputoctets', 'framedipaddress', 'servicetype', 'nasporttype', 'callingstationid', 'acctterminatecause'])
            ->when($this->search !== '', function ($q) {
                $term = '%' . $this->search . '%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('username', 'like', $term)
                        ->orWhere('nasipaddress', 'like', $term)
                        ->orWhere('acctsessionid', 'like', $term);
                });
            })
            ->when($this->nasFilter !== '', fn ($q) => $q->where('nasipaddress', $this->nasFilter))
            ->orderByDesc('acctstarttime');
    }

    protected function authLogsQuery()
    {
        return RadPostAuth::query()
            ->select(['id', 'username', 'reply', 'message', 'created_at'])
            ->when($this->search !== '', fn ($q) => $q->where('username', 'like', '%' . $this->search . '%'))
            ->when($this->replyFilter !== '', fn ($q) => $q->where('reply', $this->replyFilter))
            ->orderByDesc('id');
    }

    protected function accountingQuery()
    {
        if (Schema::hasTable('radacct_event')) {
            return DB::table('radacct_event')
                ->select(['id', 'username', 'acctsessionid', 'nasipaddress', 'status', 'event_time', 'received_at', 'input_octets', 'output_octets', 'session_time', 'terminate_cause'])
                ->when($this->search !== '', function ($q) {
                    $term = '%' . $this->search . '%';
                    $q->where(function ($inner) use ($term) {
                        $inner->where('username', 'like', $term)
                            ->orWhere('acctsessionid', 'like', $term)
                            ->orWhere('nasipaddress', 'like', $term);
                    });
                })
                ->when($this->eventFilter !== '', fn ($q) => $q->where('status', (int) $this->eventFilter))
                ->orderByDesc('id');
        }

        return Radacct::query()
            ->select(['radacctid as id', 'username', 'acctsessionid', 'nasipaddress', 'acctstarttime', 'acctupdatetime', 'acctstoptime', 'acctinputoctets', 'acctoutputoctets', 'acctterminatecause'])
            ->when($this->search !== '', fn ($q) => $q->where('username', 'like', '%' . $this->search . '%'))
            ->orderByDesc('radacctid');
    }

    protected function nasRows(): array
    {
        $online = Radacct::whereNull('acctstoptime')
            ->select('nasipaddress', DB::raw('COUNT(*) as total'))
            ->groupBy('nasipaddress')
            ->pluck('total', 'nasipaddress');

        return Nas::orderBy('name')->get()->map(function (Nas $nas) use ($online) {
            return [
                'id' => $nas->id,
                'name' => $nas->name,
                'ipaddress' => $nas->ipaddress,
                'enabled' => (bool) $nas->is_enabled,
                'active_sessions' => (int) ($online[$nas->ipaddress] ?? 0),
                'last_accounting' => Radacct::where('nasipaddress', $nas->ipaddress)->max('acctupdatetime'),
                'last_session_start' => Radacct::where('nasipaddress', $nas->ipaddress)->max('acctstarttime'),
            ];
        })->all();
    }

    protected function multiLoginRows()
    {
        $rows = Radacct::whereNull('acctstoptime')
            ->select('username', DB::raw('COUNT(*) as active'), DB::raw('GROUP_CONCAT(DISTINCT nasipaddress) as nas_list'))
            ->groupBy('username')
            ->havingRaw('COUNT(*) > 1')
            ->orderByDesc('active')
            ->paginate(20);

        return $rows;
    }

    protected function counters(): array
    {
        $since = now()->subDay();
        $open = Radacct::whereNull('acctstoptime')->count();
        $todayAuth = RadPostAuth::where('created_at', '>=', $since);
        $accept = (clone $todayAuth)->where('reply', 'Access-Accept')->count();
        $reject = (clone $todayAuth)->where('reply', 'Access-Reject')->count();
        $errors = (clone $todayAuth)->whereNotIn('reply', ['Access-Accept', 'Access-Reject'])->count();
        $nasCount = Nas::count();
        $nasEnabled = Nas::where('is_enabled', 1)->count();
        $stale = Radacct::whereNull('acctstoptime')
            ->where(function ($q) {
                $q->whereNull('acctupdatetime')->orWhere('acctupdatetime', '<', now()->subMinutes(10));
            })->count();
        $events = Schema::hasTable('radacct_event') ? DB::table('radacct_event')->where('created_at', '>=', $since)->count() : 0;

        return [
            'open_sessions' => $open,
            'accept_24h' => $accept,
            'reject_24h' => $reject,
            'errors_24h' => $errors,
            'auth_24h' => $accept + $reject + $errors,
            'nas_total' => $nasCount,
            'nas_enabled' => $nasEnabled,
            'stale_sessions' => $stale,
            'accounting_24h' => $events,
            'accept_rate' => ($accept + $reject + $errors) > 0 ? round($accept / ($accept + $reject + $errors) * 100, 1) : null,
        ];
    }
}
