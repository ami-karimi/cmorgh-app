@props([
    'accounts' => [],
    'role' => 'agent',
    'listRoute' => 'reseller.accounts.index',
    'detailRoute' => 'reseller.accounts.show',
])
@php
    $count = count($accounts);
    $first = $accounts[0] ?? null;
    $isWireguard = $first && $first['service_group'] === 'wireguard';
    $isRadius = $first && in_array($first['service_group'], ['l2tp_cisco', 'openvpn'], true);
    $isV2ray = $first && ($first['is_v2ray'] ?? false);
@endphp
<div class="acct-modal" role="dialog" aria-modal="true" aria-labelledby="acct-result-title"
     x-data
     x-init="document.body.style.overflow = 'hidden'; $nextTick(() => $refs.closeButton?.focus())"
     x-destroy="document.body.style.overflow = ''"
     @keydown.escape.window="$wire.closeResultModal()">
    <div class="acct-modal-panel">
        <div class="acct-modal-head">
            <span class="acct-modal-icon"><x-ui.icon name="check" /></span>
            <div>
                <h2 id="acct-result-title">
                    {{ $count === 1 ? 'اکانت با موفقیت ساخته شد' : number_format($count) . ' اکانت با موفقیت ساخته شد' }}
                </h2>
                <p>مشخصات اتصال را همین حالا کپی یا دانلود کنید؛ رمزها فقط در این بخش نمایش داده می‌شوند.</p>
            </div>
            <button type="button" wire:click="closeResultModal" class="acct-modal-close" aria-label="بستن نتیجه" x-ref="closeButton">
                <x-ui.icon name="close" />
            </button>
        </div>

        <div class="acct-modal-body">
            @if ($count === 0)
                <p class="acct-hint">نتیجه‌ای برای نمایش وجود ندارد.</p>
            @elseif ($count === 1 && $first)
                <div class="acct-result-card">
                    <div class="acct-result-head">
                        <span class="commerce-badge commerce-badge-success">{{ $first['protocol_name'] }}</span>
                        <strong>{{ $first['group_name'] ?: 'اکانت جدید' }}</strong>
                    </div>

                    <div class="acct-result-secret">
                        <div class="acct-copy-field">
                            <span>نام کاربری</span>
                            <div>
                                <b>{{ $first['username'] }}</b>
                                <x-account-creation.copy-button :value="$first['username']" label="نام کاربری" />
                            </div>
                        </div>
                        <div class="acct-copy-field">
                            <span>کلمه عبور</span>
                            <div>
                                <b class="is-secret">{{ $first['password'] }}</b>
                                <x-account-creation.copy-button :value="$first['password']" label="کلمه عبور" />
                            </div>
                        </div>
                    </div>

                    @if ($isV2ray)
                        <div class="acct-copy-field">
                            <span>سرور (V2Ray)</span>
                            <div>
                                <b>{{ $first['server_name'] ?: '—' }}</b>
                                @if (!empty($first['v2ray_protocol']))
                                    <span class="commerce-badge shrink-0" dir="ltr">{{ strtoupper($first['v2ray_protocol']) }}</span>
                                @endif
                            </div>
                        </div>
                        @if (!empty($first['subscription_url']))
                            <div class="acct-copy-field">
                                <span>لینک اشتراک</span>
                                <div>
                                    <b dir="ltr" class="text-[11px] break-all">{{ $first['subscription_url'] }}</b>
                                    <x-account-creation.copy-button :value="$first['subscription_url']" label="لینک اشتراک" />
                                </div>
                            </div>
                            <div class="flex justify-center py-3">
                                <x-v2ray.qr :text="$first['subscription_url']" :size="176" title="اسکن با v2rayNG / Hiddify" />
                            </div>
                            <p class="acct-hint">این لینک را در v2rayNG یا Hiddify وارد کنید؛ محتوای اشتراک مستقیماً از پنل سرویس‌دهنده به‌روز می‌شود.</p>
                        @else
                            <p class="acct-hint text-rose-400">لینک اشتراک ساخته نشد؛ از صفحه سرویس، وضعیت همگام‌سازی را بررسی کنید.</p>
                        @endif
                    @endif

                    @if ($isWireguard)
                        <div class="acct-copy-field">
                            <span>سرور و Endpoint</span>
                            <div>
                                <b dir="ltr">{{ $first['server_host'] ?: ($first['server_name'] ?: '—') }}</b>
                                @if ($first['server_location'])
                                    <span class="commerce-badge shrink-0">{{ $first['server_location'] }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="acct-result-actions">
                            @if ($first['config_url'])
                                <a href="{{ $first['config_url'] }}" class="commerce-button">
                                    <x-ui.icon name="download" /> دانلود فایل کانفیگ
                                </a>
                            @endif
                            @if ($first['config_text'])
                                <button type="button" class="commerce-button commerce-button-quiet"
                                        data-copy="{{ $first['config_text'] }}" data-label="کانفیگ"
                                        onclick="window.copyToClipboard(this.dataset.copy, this.dataset.label)">
                                    <x-ui.icon name="copy" /> کپی کانفیگ
                                </button>
                            @endif
                            @if ($first['qr_url'])
                                <a href="{{ $first['qr_url'] }}" target="_blank" rel="noopener" class="commerce-button commerce-button-quiet">
                                    <x-ui.icon name="qr" /> QR
                                </a>
                            @endif
                        </div>
                        <p class="acct-hint">
                            کانفیگ را در اپلیکیشن WireGuard وارد کنید. اگر فایل را گم کردید، از صفحه جزئیات اکانت دوباره دانلود کنید.
                        </p>
                    @elseif ($isRadius)
                        <div class="acct-copy-field">
                            <span>نوع اتصال</span>
                            <div>
                                <b dir="ltr">{{ in_array($first['service_group'], ['l2tp_cisco', 'l2tp', 'openvpn'], true) ? 'L2TP / OpenVPN' : $first['protocol_name'] }}</b>
                            </div>
                        </div>
                        @if (count($first['connection_hosts']) > 0)
                            <details class="acct-connection-list">
                                <summary>
                                    سرورهای قابل اتصال ({{ number_format(count($first['connection_hosts'])) }})
                                    <x-ui.icon name="chevron" class="w-3 h-3" />
                                </summary>
                                <ul>
                                    @foreach ($first['connection_hosts'] as $host)
                                        <li>
                                            <b>{{ $host['name'] }}</b>
                                            @if ($host['location'] !== '')
                                                <span>{{ $host['location'] }}</span>
                                            @endif
                                            <code>{{ $host['host'] }}</code>
                                            @if (($host['protocols'] ?? '') !== '')
                                                <span class="acct-server-flag">{{ $host['protocols'] }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                                <p class="acct-hint mt-1">اکانت روی شبکه رادیوس فعال است؛ با همین نام کاربری و رمز می‌توانید به هر یک از سرورهای بالا متصل شوید.</p>
                            </details>
                        @else
                            <p class="acct-hint">سرور اتصال به‌صورت خودکار توسط شبکه تعیین می‌شود؛ در صورت نیاز با پشتیبانی تماس بگیرید.</p>
                        @endif
                        <p class="acct-hint">در تنظیمات دستگاه، نوع اتصال را مطابق پروتکل انتخاب و نام کاربری و رمز بالا را وارد کنید.</p>
                    @endif

                    @if ($first['id'])
                        <div class="acct-result-actions">
                            <a href="{{ route($detailRoute, $first['id']) }}" wire:navigate class="commerce-button commerce-button-quiet">
                                <x-ui.icon name="external" /> مشاهده جزئیات اکانت
                            </a>
                        </div>
                    @endif
                </div>
            @else
                <div class="acct-note">
                    <x-ui.icon name="check" />
                    <div>
                        <strong>{{ number_format($count) }} اکانت ساخته شد</strong>
                        @if ($first && $first['service_group'] === 'wireguard')
                            نام کاربری و رمز هر اکانت در فهرست زیر آمده است. برای نگهداری، فایل کانفیگ وایرگارد را دانلود کنید.
                        @else
                            نام کاربری و رمز هر اکانت در فهرست زیر آمده است. با همین مشخصات می‌توانید به شبکه متصل شوید.
                        @endif
                    </div>
                </div>
                <div class="grid gap-1.5">
                    @foreach ($accounts as $account)
                        <div class="acct-result-bulk-row" wire:key="result-account-{{ $account['id'] ?? $loop->index }}">
                            <div class="min-w-0">
                                <b>{{ $account['username'] }}</b>
                                <span class="text-zinc-500"> / </span>
                                <span dir="ltr">{{ $account['password'] }}</span>
                            </div>
                            <div class="flex shrink-0 items-center gap-1">
                                <x-account-creation.copy-button :value="$account['username']" label="نام کاربری" />
                                <x-account-creation.copy-button :value="$account['password']" label="کلمه عبور" />
                                @if ($account['config_url'])
                                    <a href="{{ $account['config_url'] }}" class="acct-copy-button" title="دانلود کانفیگ" aria-label="دانلود کانفیگ">
                                        <x-ui.icon name="download" />
                                    </a>
                                @endif
                                @if ($account['id'])
                                    <a href="{{ route($detailRoute, $account['id']) }}" wire:navigate class="acct-copy-button" title="جزئیات اکانت" aria-label="جزئیات اکانت">
                                        <x-ui.icon name="external" />
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="acct-modal-foot">
            <button type="button" wire:click="createAnother" class="commerce-button">
                <x-ui.icon name="plus" /> ساخت اکانت دیگر
            </button>
            <a href="{{ route($listRoute) }}" wire:navigate class="commerce-button commerce-button-secondary">
                <x-ui.icon name="arrow" /> مشاهده لیست اکانت‌ها
            </a>
        </div>
    </div>
</div>
