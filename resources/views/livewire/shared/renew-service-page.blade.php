<div class="rp rp-{{ $role }}" dir="rtl">
    <x-feature-unavailable :feature="\App\Services\SiteFeatures::RENEWAL" />
    <style>
        .rp {
            --rp-bg: #080f1d;
            --rp-card: #111c2e;
            --rp-card-2: #0b1524;
            --rp-border: #243247;
            --rp-text: #f8fafc;
            --rp-muted: #94a3b8;
            --rp-accent: #3b82f6;
            --rp-accent-2: #f59e0b;
            --rp-success: #10b981;
            --rp-danger: #ef4444;
            --rp-radius: 18px;
            color: var(--rp-text);
            font-family: inherit;
            padding-bottom: 2rem;
        }
        .rp-admin {
            --rp-bg: #09090b;
            --rp-card: #18181b;
            --rp-card-2: #111113;
            --rp-border: #27272a;
            --rp-muted: #a1a1aa;
            --rp-accent: #3b82f6;
        }
        .rp-customer {
            --rp-bg: #080f1d;
            --rp-card: #111c2e;
            --rp-card-2: #0c1727;
            --rp-border: #243247;
            --rp-accent: #10b981;
            --rp-accent-2: #3b82f6;
        }
        .rp * { box-sizing: border-box; }
        .rp a { color: inherit; text-decoration: none; }
        .rp-topbar { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; flex-wrap: wrap; }
        .rp-crumb { display: flex; align-items: center; gap: .5rem; color: var(--rp-muted); font-size: .72rem; font-weight: 700; }
        .rp-crumb a:hover { color: var(--rp-text); }
        .rp-title { font-size: clamp(1.25rem, 2.2vw, 1.75rem); font-weight: 900; letter-spacing: -.02em; margin: .35rem 0 0; }
        .rp-subtitle { color: var(--rp-muted); font-size: .78rem; margin-top: .35rem; line-height: 1.9; }
        .rp-layout { display: grid; grid-template-columns: minmax(0, 1fr) 350px; gap: 1.15rem; align-items: start; }
        .rp-main { display: flex; flex-direction: column; gap: 1.15rem; min-width: 0; }
        .rp-aside { position: sticky; top: 1rem; display: flex; flex-direction: column; gap: 1.15rem; }
        .rp-card { background: linear-gradient(180deg, color-mix(in srgb, var(--rp-card) 96%, white 4%), var(--rp-card)); border: 1px solid var(--rp-border); border-radius: var(--rp-radius); box-shadow: 0 18px 50px -30px rgba(0,0,0,.8); overflow: hidden; }
        .rp-card-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 1.05rem 1.2rem; border-bottom: 1px solid var(--rp-border); background: color-mix(in srgb, var(--rp-card-2) 75%, transparent); }
        .rp-card-body { padding: 1.2rem; }
        .rp-step { display: inline-flex; align-items: center; justify-content: center; width: 1.65rem; height: 1.65rem; border-radius: 999px; background: color-mix(in srgb, var(--rp-accent) 14%, transparent); color: var(--rp-accent); font-size: .72rem; font-weight: 900; margin-inline-end: .55rem; }
        .rp-h2 { font-size: .92rem; font-weight: 900; display: flex; align-items: center; gap: .25rem; margin: 0; }
        .rp-muted { color: var(--rp-muted); }
        .rp-small { font-size: .72rem; }
        .rp-badge { display: inline-flex; align-items: center; gap: .35rem; border: 1px solid var(--rp-border); background: color-mix(in srgb, var(--rp-card-2) 80%, transparent); color: var(--rp-muted); padding: .35rem .65rem; border-radius: 999px; font-size: .68rem; font-weight: 800; white-space: nowrap; }
        .rp-badge-accent { color: var(--rp-accent); border-color: color-mix(in srgb, var(--rp-accent) 40%, transparent); background: color-mix(in srgb, var(--rp-accent) 10%, transparent); }
        .rp-badge-success { color: var(--rp-success); border-color: color-mix(in srgb, var(--rp-success) 40%, transparent); background: color-mix(in srgb, var(--rp-success) 10%, transparent); }
        .rp-badge-danger { color: #fda4af; border-color: rgba(244,63,94,.35); background: rgba(244,63,94,.10); }
        .rp-badge-pending { color: #fcd34d; border-color: rgba(245,158,11,.35); background: rgba(245,158,11,.10); }
        .rp-service-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; }
        .rp-fact { background: var(--rp-card-2); border: 1px solid var(--rp-border); border-radius: 13px; padding: .8rem .85rem; min-width: 0; }
        .rp-fact span { display: block; color: var(--rp-muted); font-size: .65rem; font-weight: 700; margin-bottom: .35rem; }
        .rp-fact strong { display: block; color: var(--rp-text); font-size: .82rem; font-weight: 900; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .rp-protocols { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }
        .rp-protocol { text-align: right; border: 1px solid var(--rp-border); background: var(--rp-card-2); color: var(--rp-text); border-radius: 14px; padding: .9rem; cursor: pointer; transition: .18s ease; position: relative; }
        .rp-protocol:hover:not(:disabled) { border-color: color-mix(in srgb, var(--rp-accent) 55%, var(--rp-border)); transform: translateY(-1px); }
        .rp-protocol.selected { border-color: var(--rp-accent); background: color-mix(in srgb, var(--rp-accent) 10%, var(--rp-card-2)); box-shadow: 0 0 0 1px color-mix(in srgb, var(--rp-accent) 45%, transparent) inset; }
        .rp-protocol:disabled { opacity: .45; cursor: not-allowed; }
        .rp-protocol-name { display: flex; align-items: center; justify-content: space-between; gap: .5rem; font-weight: 900; font-size: .84rem; }
        .rp-protocol-desc { color: var(--rp-muted); font-size: .66rem; margin-top: .4rem; line-height: 1.8; }
        .rp-tabs { display: inline-flex; gap: .35rem; padding: .3rem; background: var(--rp-card-2); border: 1px solid var(--rp-border); border-radius: 13px; }
        .rp-tab { border: 0; background: transparent; color: var(--rp-muted); border-radius: 10px; padding: .55rem .85rem; font-size: .72rem; font-weight: 900; cursor: pointer; display: inline-flex; align-items: center; gap: .4rem; }
        .rp-tab.selected { background: color-mix(in srgb, var(--rp-accent) 16%, transparent); color: var(--rp-accent); }
        .rp-tab-count { border-radius: 999px; background: rgba(255,255,255,.08); padding: .05rem .35rem; font-size: .6rem; }
        .rp-plans { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .8rem; }
        .rp-plan { text-align: right; border: 1px solid var(--rp-border); background: var(--rp-card-2); border-radius: 15px; padding: 1rem; cursor: pointer; transition: .18s ease; position: relative; display: flex; flex-direction: column; gap: .65rem; }
        .rp-plan:hover { border-color: color-mix(in srgb, var(--rp-accent) 55%, var(--rp-border)); transform: translateY(-1px); }
        .rp-plan.selected { border-color: var(--rp-accent); background: linear-gradient(180deg, color-mix(in srgb, var(--rp-accent) 10%, var(--rp-card-2)), var(--rp-card-2)); box-shadow: 0 0 0 1px color-mix(in srgb, var(--rp-accent) 45%, transparent) inset; }
        .rp-plan-top { display: flex; align-items: flex-start; justify-content: space-between; gap: .6rem; }
        .rp-plan-name { font-size: .82rem; font-weight: 900; line-height: 1.7; }
        .rp-plan-price { color: var(--rp-accent); font-size: .9rem; font-weight: 900; white-space: nowrap; }
        .rp-plan-facts { display: flex; flex-wrap: wrap; gap: .35rem; }
        .rp-chip { border: 1px solid var(--rp-border); background: rgba(255,255,255,.03); color: var(--rp-muted); border-radius: 8px; padding: .25rem .45rem; font-size: .62rem; font-weight: 700; }
        .rp-plan-foot { display: flex; align-items: center; justify-content: space-between; gap: .5rem; border-top: 1px solid var(--rp-border); padding-top: .55rem; margin-top: auto; }
        .rp-plan-check { width: 1.15rem; height: 1.15rem; border-radius: 999px; border: 1px solid var(--rp-border); display: inline-flex; align-items: center; justify-content: center; color: transparent; font-size: .65rem; }
        .rp-plan.selected .rp-plan-check { background: var(--rp-accent); border-color: var(--rp-accent); color: #fff; }
        .rp-empty { border: 1px dashed var(--rp-border); border-radius: 15px; padding: 1.4rem; text-align: center; color: var(--rp-muted); font-size: .75rem; line-height: 1.9; }
        .rp-alert { border-radius: 13px; padding: .8rem .9rem; font-size: .72rem; font-weight: 700; line-height: 1.9; border: 1px solid transparent; }
        .rp-alert-warning { color: #fcd34d; background: rgba(245,158,11,.08); border-color: rgba(245,158,11,.28); }
        .rp-alert-danger { color: #fda4af; background: rgba(244,63,94,.08); border-color: rgba(244,63,94,.28); }
        .rp-alert-info { color: color-mix(in srgb, var(--rp-accent) 80%, white 20%); background: color-mix(in srgb, var(--rp-accent) 8%, transparent); border-color: color-mix(in srgb, var(--rp-accent) 28%, transparent); }
        .rp-alert-success { color: #6ee7b7; background: rgba(16,185,129,.08); border-color: rgba(16,185,129,.28); }
        .rp-compare { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .72rem; }
        .rp-compare th, .rp-compare td { padding: .7rem .6rem; border-bottom: 1px solid var(--rp-border); text-align: right; vertical-align: top; }
        .rp-compare thead th { color: var(--rp-muted); font-size: .64rem; font-weight: 800; }
        .rp-compare tr:last-child td { border-bottom: 0; }
        .rp-compare .is-changed { background: color-mix(in srgb, var(--rp-accent) 6%, transparent); }
        .rp-compare .is-critical { color: #fcd34d; }
        .rp-summary { display: flex; flex-direction: column; gap: .6rem; font-size: .74rem; }
        .rp-summary-row { display: flex; align-items: center; justify-content: space-between; gap: .6rem; color: var(--rp-muted); }
        .rp-summary-row strong { color: var(--rp-text); font-weight: 900; }
        .rp-summary-row.total { border-top: 1px dashed var(--rp-border); padding-top: .65rem; margin-top: .15rem; color: var(--rp-text); font-weight: 900; }
        .rp-summary-row.total strong { color: var(--rp-accent); font-size: .95rem; }
        .rp-summary-row.after { color: var(--rp-muted); }
        .rp-toggle { display: flex; align-items: flex-start; gap: .55rem; padding: .65rem; border: 1px solid var(--rp-border); border-radius: 11px; background: var(--rp-card-2); cursor: pointer; }
        .rp-toggle input { margin-top: .15rem; accent-color: var(--rp-accent); }
        .rp-toggle span { display: block; font-size: .69rem; font-weight: 800; line-height: 1.7; }
        .rp-toggle small { display: block; color: var(--rp-muted); font-size: .62rem; margin-top: .15rem; }
        .rp-btn { display: inline-flex; align-items: center; justify-content: center; gap: .45rem; border-radius: 12px; padding: .8rem 1rem; font-size: .74rem; font-weight: 900; border: 1px solid transparent; cursor: pointer; transition: .18s ease; }
        .rp-btn:disabled { opacity: .45; cursor: not-allowed; }
        .rp-btn-primary { background: var(--rp-accent); color: #fff; box-shadow: 0 12px 30px -14px color-mix(in srgb, var(--rp-accent) 80%, transparent); }
        .rp-btn-primary:hover:not(:disabled) { filter: brightness(1.08); transform: translateY(-1px); }
        .rp-btn-ghost { background: var(--rp-card-2); color: var(--rp-text); border-color: var(--rp-border); }
        .rp-btn-ghost:hover { border-color: color-mix(in srgb, var(--rp-accent) 45%, var(--rp-border)); }
        .rp-btn-danger { background: var(--rp-danger); color: #fff; }
        .rp-btn-block { width: 100%; }
        .rp-actions { display: flex; flex-direction: column; gap: .55rem; }
        .rp-modal { position: fixed; inset: 0; z-index: 120; display: flex; align-items: center; justify-content: center; padding: 1rem; background: rgba(2,6,23,.82); backdrop-filter: blur(8px); }
        .rp-modal-card { width: 100%; max-width: 520px; background: var(--rp-card); border: 1px solid var(--rp-border); border-radius: 20px; box-shadow: 0 30px 80px -20px rgba(0,0,0,.8); overflow: hidden; }
        .rp-modal-body { padding: 1.35rem; color: var(--rp-text); font-size: .78rem; line-height: 2.1; }
        .rp-modal-actions { display: flex; gap: .6rem; padding: 1rem 1.35rem 1.35rem; }
        .rp-modal-actions .rp-btn { flex: 1; }
        .rp-success { border: 1px solid rgba(16,185,129,.35); background: linear-gradient(180deg, rgba(16,185,129,.10), transparent); border-radius: var(--rp-radius); padding: 1.2rem; }
        .rp-success h3 { margin: 0 0 .4rem; font-size: 1rem; font-weight: 900; color: #6ee7b7; }
        .rp-connection { margin-top: .8rem; display: grid; gap: .5rem; }
        .rp-connection-row { display: flex; justify-content: space-between; gap: .6rem; background: rgba(0,0,0,.18); border: 1px solid var(--rp-border); border-radius: 10px; padding: .55rem .7rem; font-size: .7rem; }
        .rp-connection-row code { color: var(--rp-accent); word-break: break-all; }
        .rp-history { display: flex; flex-direction: column; gap: .5rem; }
        .rp-history-row { border: 1px solid var(--rp-border); border-radius: 11px; padding: .6rem .7rem; background: var(--rp-card-2); }
        .rp-history-top { display: flex; justify-content: space-between; gap: .5rem; font-size: .68rem; font-weight: 800; }
        .rp-history-meta { color: var(--rp-muted); font-size: .6rem; margin-top: .25rem; }
        .rp-search { width: 100%; background: var(--rp-card-2); border: 1px solid var(--rp-border); border-radius: 10px; color: var(--rp-text); padding: .6rem .7rem; font-size: .72rem; outline: none; }
        .rp-search:focus { border-color: color-mix(in srgb, var(--rp-accent) 55%, var(--rp-border)); }
        .rp-divider { height: 1px; background: var(--rp-border); margin: .85rem 0; }
        .rp-inline { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
        .rp-spacer { flex: 1; }
        .rp-role-note { font-size: .64rem; color: var(--rp-muted); line-height: 1.8; }
        @media (max-width: 1100px) {
            .rp-layout { grid-template-columns: minmax(0, 1fr); }
            .rp-aside { position: static; }
        }
        @media (max-width: 720px) {
            .rp-service-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .rp-plans { grid-template-columns: 1fr; }
            .rp-protocols { grid-template-columns: 1fr; }
            .rp-card-head { padding: .9rem 1rem; }
            .rp-card-body { padding: 1rem; }
        }
    </style>

    <div class="rp-topbar">
        <div>
            <div class="rp-crumb">
                <a href="{{ $backUrl }}">سرویس‌ها</a>
                <span>/</span>
                <span>تمدید و مدیریت سرویس</span>
            </div>
            <h1 class="rp-title">تمدید و مدیریت سرویس</h1>
            <p class="rp-subtitle">
                مشخصات فعلی سرویس به‌صورت پیش‌فرض انتخاب شده است. تمدید عادی، تغییر پلن و تغییر نوع سرویس سه عملیات مستقل هستند.
            </p>
        </div>
        <div class="rp-inline">
            <span class="rp-badge">{{ $role === 'admin' ? 'پنل مدیریت' : ($role === 'reseller' ? 'پنل نمایندگی' : 'پنل کاربری') }}</span>
            <a href="{{ $backUrl }}" class="rp-btn rp-btn-ghost">بازگشت</a>
        </div>
    </div>

    @if($success)
        <div class="rp-success" style="margin-bottom:1rem;">
            <h3>{{ $success['message'] }}</h3>
            <p class="rp-small rp-muted" style="margin:0;">
                انقضای جدید:
                <strong style="color:var(--rp-text)">
                    {{ $success['expiry']['text'] ?? ($success['account']->expire_date ? \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($success['account']->expire_date))->format('Y/m/d H:i') : 'پس از اولین اتصال') }}
                </strong>
            </p>

            @if(!empty($success['connection']))
                <div class="rp-connection">
                    @if(($success['connection']['protocol'] ?? '') === 'wireguard')
                        <div class="rp-connection-row"><span>نام کانفیگ</span><code>{{ $success['connection']['config_profile'] ?? '—' }}</code></div>
                        <div class="rp-connection-row"><span>سرور</span><strong>{{ $success['connection']['server'] ?? '—' }}</strong></div>
                        <div class="rp-connection-row"><span>IP</span><code>{{ $success['connection']['ip'] ?? '—' }}</code></div>
                        @if(!empty($success['connection']['config_url']))
                            <a class="rp-btn rp-btn-primary" href="{{ $success['connection']['config_url'] }}">دریافت فایل کانفیگ جدید</a>
                        @endif
                    @else
                        <div class="rp-connection-row"><span>نام کاربری</span><code>{{ $success['connection']['username'] ?? '—' }}</code></div>
                        <div class="rp-connection-row"><span>رمز عبور جدید</span><code>{{ $success['connection']['password'] ?? '—' }}</code></div>
                        @foreach(($success['connection']['hosts'] ?? []) as $host)
                            <div class="rp-connection-row"><span>{{ $host['name'] }}</span><code>{{ $host['host'] }}</code></div>
                        @endforeach
                    @endif
                </div>
            @endif

            <div class="rp-inline" style="margin-top:1rem;">
                <a href="{{ $backUrl }}" class="rp-btn rp-btn-primary">بازگشت به سرویس</a>
                <button type="button" class="rp-btn rp-btn-ghost" wire:click="dismissSuccess">عملیات جدید</button>
            </div>
        </div>
    @endif

    @if($flashError)
        <div class="rp-alert rp-alert-danger" style="margin-bottom:1rem;">{{ $flashError }}</div>
    @endif

    @if($quote && !$quote['allowed'])
        <div class="rp-alert rp-alert-danger" style="margin-bottom:1rem;">
            @foreach($quote['errors'] as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="rp-layout">
        <div class="rp-main">
            {{-- بخش ۱: اطلاعات سرویس فعلی --}}
            <section class="rp-card">
                <div class="rp-card-head">
                    <div class="rp-inline">
                        <span class="rp-step">۱</span>
                        <h2 class="rp-h2">اطلاعات سرویس فعلی</h2>
                    </div>
                    <div class="rp-inline">
                        <span class="rp-badge {{ $current['status_class'] === 'is-active' ? 'rp-badge-success' : ($current['status_class'] === 'is-pending' ? 'rp-badge-pending' : 'rp-badge-danger') }}">
                            {{ $current['status_label'] }}
                        </span>
                        <span class="rp-badge rp-badge-accent">Current Service: {{ $current['service_group_label'] }}</span>
                    </div>
                </div>
                <div class="rp-card-body">
                    <div class="rp-service-grid">
                        <div class="rp-fact"><span>نام کاربر / مشتری</span><strong>{{ $current['customer_name'] }}</strong></div>
                        <div class="rp-fact"><span>شناسه سرویس</span><strong>#{{ $current['id'] }} · {{ $current['username'] }}</strong></div>
                        <div class="rp-fact"><span>نوع سرویس</span><strong>{{ $current['service_group_label'] }}</strong></div>
                        <div class="rp-fact"><span>سرور</span><strong>{{ $current['server'] }}</strong></div>
                        <div class="rp-fact"><span>گروه فعلی</span><strong>{{ $current['group_name'] }}</strong></div>
                        <div class="rp-fact"><span>حجم باقی‌مانده</span><strong>{{ $current['remaining_volume'] }}</strong></div>
                        <div class="rp-fact"><span>تاریخ انقضا</span><strong>{{ $current['expire_text'] }}</strong></div>
                        <div class="rp-fact"><span>تعداد کاربران مجاز</span><strong>{{ $current['multi_login'] }}</strong></div>
                    </div>

                    <div class="rp-divider"></div>

                    <div class="rp-inline">
                        <span class="rp-badge">سیاست اعتبار: {{ $current['policy_label'] }}</span>
                        <span class="rp-badge">حجم کل: {{ $current['max_usage'] }}</span>
                        <span class="rp-badge">مصرف‌شده: {{ $current['used'] }}</span>
                        @if(isset($current['group_enabled']) && !$current['group_enabled'])
                            <span class="rp-badge rp-badge-danger">گروه فعلی غیرفعال است</span>
                        @endif
                    </div>
                </div>
            </section>

            {{-- بخش ۲: انتخاب نوع سرویس --}}
            <section class="rp-card">
                <div class="rp-card-head">
                    <div class="rp-inline">
                        <span class="rp-step">۲</span>
                        <h2 class="rp-h2">انتخاب نوع سرویس</h2>
                    </div>
                    @if($quote && $quote['migration'])
                        <span class="rp-badge rp-badge-danger">Service Type Change / Migration</span>
                    @endif
                </div>
                <div class="rp-card-body">
                    <div class="rp-protocols">
                        @foreach($protocolOptions as $option)
                            <button type="button"
                                    class="rp-protocol {{ $protocol === $option['key'] ? 'selected' : '' }}"
                                    wire:click="selectProtocol('{{ $option['key'] }}')"
                                    @disabled((!$option['enabled'] || !$option['migration_allowed'] || $option['plan_count'] === 0) && !$option['is_current'])>
                                <span class="rp-protocol-name">
                                    <span>{{ $option['label'] }}</span>
                                    @if($option['is_current'])
                                        <span class="rp-badge rp-badge-success">سرویس فعلی</span>
                                    @elseif($option['migration_allowed'])
                                        <span class="rp-badge">تغییر نوع</span>
                                    @else
                                        <span class="rp-badge">غیرفعال</span>
                                    @endif
                                </span>
                                <span class="rp-protocol-desc">
                                    {{ $option['is_current'] ? 'نوع فعلی سرویس؛ تمدید عادی روی همین پروتکل انجام می‌شود.' : ($option['plan_count'] > 0 ? number_format($option['plan_count']) . ' پلن قابل انتخاب' : 'پلن فعالی برای این پروتکل وجود ندارد') }}
                                </span>
                            </button>
                        @endforeach
                    </div>
                    @if($quote && $quote['migration'])
                        <div class="rp-alert rp-alert-warning" style="margin-top:.85rem;">
                            شما در حال تغییر نوع سرویس هستید. این عملیات تمدید عادی نیست و کانفیگ فعلی حذف یا غیرفعال می‌شود.
                        </div>
                    @endif
                </div>
            </section>

            {{-- بخش ۳ و ۴: نوع پلن و انتخاب گروه --}}
            <section class="rp-card">
                <div class="rp-card-head">
                    <div class="rp-inline">
                        <span class="rp-step">۳</span>
                        <h2 class="rp-h2">نوع پلن و انتخاب گروه</h2>
                    </div>
                    <div class="rp-tabs" role="tablist" aria-label="نوع پلن">
                        <button type="button" class="rp-tab {{ $planType === 'volume' ? 'selected' : '' }}" wire:click="setPlanType('volume')">
                            حجمی <span class="rp-tab-count">{{ number_format($planTypeCounts['volume']) }}</span>
                        </button>
                        <button type="button" class="rp-tab {{ $planType === 'unlimited' ? 'selected' : '' }}" wire:click="setPlanType('unlimited')">
                            نامحدود <span class="rp-tab-count">{{ number_format($planTypeCounts['unlimited']) }}</span>
                        </button>
                    </div>
                </div>
                <div class="rp-card-body">
                    <div class="rp-inline" style="margin-bottom:.8rem;">
                        <input type="search" wire:model.live.debounce.300ms="search" class="rp-search" style="max-width:260px;" placeholder="جستجو در نام گروه…" aria-label="جستجوی گروه">
                        <span class="rp-badge">{{ $planType === 'volume' ? 'پلن‌های حجمی' : 'پلن‌های نامحدود' }}</span>
                        <span class="rp-spacer"></span>
                        <span class="rp-small rp-muted">فقط گروه‌های سازگار با پروتکل و نوع پلن نمایش داده می‌شوند.</span>
                    </div>

                    @if(count($groups) > 0)
                        <div class="rp-plans">
                            @foreach($groups as $group)
                                <button type="button" class="rp-plan {{ (string) $groupId === (string) $group['id'] ? 'selected' : '' }}"
                                        wire:click="selectGroup({{ $group['id'] }})" wire:key="renew-plan-{{ $group['id'] }}">
                                    <div class="rp-plan-top">
                                        <span class="rp-plan-name">{{ $group['name'] }}</span>
                                        <span class="rp-plan-price">{{ $group['price_label'] }}</span>
                                    </div>
                                    <div class="rp-inline">
                                        <span class="rp-badge rp-badge-accent">{{ $group['protocol_label'] }}</span>
                                        <span class="rp-badge">{{ $group['plan_type_label'] }}</span>
                                        @if($group['is_current'])
                                            <span class="rp-badge rp-badge-success">گروه فعلی</span>
                                        @endif
                                        @if($group['is_migration'])
                                            <span class="rp-badge rp-badge-danger">Migration</span>
                                        @endif
                                    </div>
                                    <div class="rp-plan-facts">
                                        @foreach($group['features'] as $feature)
                                            <span class="rp-chip">{{ $feature }}</span>
                                        @endforeach
                                    </div>
                                    <div class="rp-plan-foot">
                                        <span class="rp-small rp-muted">{{ $group['first_login'] ? 'First Login فعال' : 'شروع از زمان فعال‌سازی' }}</span>
                                        <span class="rp-plan-check">✓</span>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div class="rp-empty">
                            برای این پروتکل و این نوع پلن، گروه فعالی وجود ندارد.
                            @if($planType === 'volume' && $planTypeCounts['unlimited'] > 0)
                                <div style="margin-top:.5rem;">در دسته نامحدود {{ number_format($planTypeCounts['unlimited']) }} پلن موجود است.</div>
                            @elseif($planType === 'unlimited' && $planTypeCounts['volume'] > 0)
                                <div style="margin-top:.5rem;">در دسته حجمی {{ number_format($planTypeCounts['volume']) }} پلن موجود است.</div>
                            @endif
                        </div>
                    @endif
                </div>
            </section>

            {{-- بخش ۵: مقایسه تغییرات --}}
            @if($quote)
                <section class="rp-card">
                    <div class="rp-card-head">
                        <div class="rp-inline">
                            <span class="rp-step">۴</span>
                            <h2 class="rp-h2">مقایسه مشخصات فعلی و جدید</h2>
                        </div>
                        @if($quote['migration'])
                            <span class="rp-badge rp-badge-danger">نیازمند تأیید Migration</span>
                        @endif
                    </div>
                    <div class="rp-card-body" style="overflow-x:auto;">
                        <table class="rp-compare">
                            <thead>
                                <tr>
                                    <th>مشخصات</th>
                                    <th>سرویس فعلی</th>
                                    <th>سرویس جدید</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($quote['comparison'] as $row)
                                    <tr class="{{ $row['changed'] ? 'is-changed' : '' }}">
                                        <td class="rp-muted">{{ $row['label'] }}</td>
                                        <td>{{ $row['current'] }}</td>
                                        <td class="{{ $row['critical'] && $row['changed'] ? 'is-critical' : '' }}">{{ $row['new'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        @if($quote['migration'])
                            <div class="rp-alert rp-alert-warning" style="margin-top:1rem;">
                                {!! nl2br(e($quote['migration_notice'])) !!}
                            </div>
                        @endif

                        @foreach($quote['warnings'] as $warning)
                            <div class="rp-alert rp-alert-warning" style="margin-top:.6rem;">{{ $warning }}</div>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- تاریخچه --}}
            @if($operations->count() > 0)
                <section class="rp-card">
                    <div class="rp-card-head">
                        <h2 class="rp-h2">تاریخچه عملیات این سرویس</h2>
                        <span class="rp-badge">{{ number_format($operations->count()) }} رکورد</span>
                    </div>
                    <div class="rp-card-body">
                        <div class="rp-history">
                            @foreach($operations as $operation)
                                <div class="rp-history-row">
                                    <div class="rp-history-top">
                                        <span>{{ $operation->type === 'migration' ? 'تغییر نوع سرویس' : 'تمدید سرویس' }}</span>
                                        <span class="rp-badge {{ $operation->status === 'completed' ? 'rp-badge-success' : ($operation->status === 'failed' ? 'rp-badge-danger' : '') }}">
                                            {{ $operation->status === 'completed' ? 'موفق' : ($operation->status === 'failed' ? 'ناموفق' : 'در حال پردازش') }}
                                        </span>
                                    </div>
                                    <div class="rp-history-meta">
                                        {{ $operation->created_at ? \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($operation->created_at))->format('Y/m/d H:i') : '—' }}
                                        · از {{ config('renewal.protocols.' . $operation->from_service_group, $operation->from_service_group) }} به {{ config('renewal.protocols.' . $operation->to_service_group, $operation->to_service_group) }}
                                        · مبلغ {{ number_format((float) $operation->price) }} تومان
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        </div>

        {{-- ستون مالی و تأیید --}}
        <aside class="rp-aside">
            <section class="rp-card">
                <div class="rp-card-head">
                    <h2 class="rp-h2">خلاصه مالی</h2>
                    <span class="rp-badge">{{ $role === 'admin' ? 'قیمت مدیریتی' : ($role === 'reseller' ? 'قیمت نمایندگی' : 'قیمت مشتری') }}</span>
                </div>
                <div class="rp-card-body">
                    @if($quote)
                        <div class="rp-summary">
                            <div class="rp-summary-row"><span>قیمت پلن (سیستم)</span><strong>{{ number_format($quote['pricing']['plan_price']) }} تومان</strong></div>
                            <div class="rp-summary-row"><span>قیمت نمایندگی (خرید)</span><strong>{{ number_format($quote['pricing']['reseller_price']) }} تومان</strong></div>
                            <div class="rp-summary-row"><span>قیمت مشتری</span><strong>{{ number_format($quote['pricing']['customer_price']) }} تومان</strong></div>
                            @if($quote['pricing']['migration_fee'] > 0)
                                <div class="rp-summary-row"><span>هزینه تغییر نوع سرویس</span><strong>{{ number_format($quote['pricing']['migration_fee']) }} تومان</strong></div>
                            @endif
                            <div class="rp-summary-row"><span>اعتبار قابل استفاده</span><strong>{{ number_format($quote['pricing']['wallet_balance']) }} تومان</strong></div>
                            <div class="rp-summary-row total"><span>مبلغ قابل پرداخت</span><strong>{{ number_format($quote['pricing']['final_payable']) }} تومان</strong></div>
                            <div class="rp-summary-row after"><span>موجودی پس از عملیات</span><strong>{{ number_format($quote['pricing']['balance_after']) }} تومان</strong></div>
                        </div>

                        <div class="rp-divider"></div>

                        @if($role !== 'customer')
                            <div style="display:flex;flex-direction:column;gap:.55rem;">
                                <label class="rp-toggle">
                                    <input type="checkbox" wire:model.live="payFromUserWallet">
                                    <span>کسر هزینه از کیف پول مشتری
                                        <small>در صورت فعال بودن، مبلغ مشتری از موجودی او کسر می‌شود.</small>
                                    </span>
                                </label>
                                <label class="rp-toggle">
                                    <input type="checkbox" wire:model.live="payFromAgentWallet" @disabled($role === 'reseller') @checked($role === 'reseller')>
                                    <span>کسر هزینه از زنجیره نمایندگان
                                        <small>{{ $role === 'reseller' ? 'هزینه عمده نمایندگی همیشه از زنجیره شما کسر می‌شود.' : 'قیمت خرید هر سطح نمایندگی به‌صورت پلکانی کسر می‌شود.' }}</small>
                                    </span>
                                </label>
                            </div>
                        @else
                            <div class="rp-alert rp-alert-info">
                                هزینه این تمدید از کیف پول شما و زنجیره نمایندگی بالادست طبق قواعد فعلی سیستم محاسبه و کسر می‌شود.
                            </div>
                        @endif

                        <div class="rp-divider"></div>

                        <div class="rp-actions">
                            @if($quote['migration'])
                                <button type="button" class="rp-btn rp-btn-primary rp-btn-block" wire:click="submit" wire:loading.attr="disabled" @disabled(!$quote['allowed'])>
                                    <span wire:loading.remove wire:target="submit">تأیید و تغییر نوع سرویس</span>
                                    <span wire:loading wire:target="submit">در حال بررسی…</span>
                                </button>
                                <div class="rp-role-note">این عملیات پس از نمایش هشدار و تأیید نهایی اجرا می‌شود.</div>
                            @else
                                <button type="button" class="rp-btn rp-btn-primary rp-btn-block" wire:click="submit" wire:loading.attr="disabled" @disabled(!$quote['allowed'])>
                                    <span wire:loading.remove wire:target="submit">تمدید سرویس</span>
                                    <span wire:loading wire:target="submit">در حال تمدید…</span>
                                </button>
                            @endif
                            <a href="{{ $backUrl }}" class="rp-btn rp-btn-ghost rp-btn-block">انصراف</a>
                        </div>
                    @else
                        <div class="rp-alert rp-alert-info">برای مشاهده خلاصه مالی، یک گروه معتبر انتخاب کنید.</div>
                    @endif
                </div>
            </section>

            @if($quote)
                <section class="rp-card">
                    <div class="rp-card-head"><h2 class="rp-h2">سیاست اعتبار پلن انتخابی</h2></div>
                    <div class="rp-card-body">
                        <div class="rp-summary">
                            <div class="rp-summary-row"><span>سیاست</span><strong>{{ $quote['target']['policy_label'] }}</strong></div>
                            <div class="rp-summary-row"><span>مدت اعتبار</span><strong>{{ $quote['target']['duration'] }}</strong></div>
                            <div class="rp-summary-row"><span>انقضای تخمینی</span><strong>{{ $quote['expiry']['text'] }}</strong></div>
                            <div class="rp-summary-row"><span>حجم</span><strong>{{ $quote['target']['volume'] }}</strong></div>
                            <div class="rp-summary-row"><span>کاربران مجاز</span><strong>{{ $quote['target']['users_label'] }}</strong></div>
                        </div>
                    </div>
                </section>
            @endif
        </aside>
    </div>

    {{-- هشدار تأیید Migration --}}
    @if($showMigrationWarning && $quote && $quote['migration'])
        <div class="rp-modal" role="dialog" aria-modal="true" aria-labelledby="migration-title">
            <div class="rp-modal-card">
                <div class="rp-card-head" style="border-bottom:1px solid var(--rp-border);">
                    <h2 class="rp-h2" id="migration-title" style="color:#fcd34d;">Service Type Change / Migration</h2>
                    <button type="button" class="rp-btn rp-btn-ghost" wire:click="cancelMigration" aria-label="بستن">×</button>
                </div>
                <div class="rp-modal-body">
                    {!! nl2br(e($quote['migration_notice'])) !!}
                    <div class="rp-alert rp-alert-warning" style="margin-top:1rem;">
                        این عملیات غیرقابل بازگشت از دید کاربر است؛ در صورت خطا، سیستم تلاش می‌کند وضعیت قبلی را بازیابی کند.
                    </div>
                </div>
                <div class="rp-modal-actions">
                    <button type="button" class="rp-btn rp-btn-ghost" wire:click="cancelMigration">انصراف</button>
                    <button type="button" class="rp-btn rp-btn-danger" wire:click="confirmMigration" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="confirmMigration">تأیید تغییر نوع سرویس</span>
                        <span wire:loading wire:target="confirmMigration">در حال اجرا…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
