<x-account-stock />
@php
    $isAdmin = ($role ?? 'agent') === 'admin';
    $selectedPlan = collect($planCards)->firstWhere('id', (int) $group_id);
    $protocolMeta = $protocolOptions[$service_group] ?? null;
    $creatorUser = $isAdmin ? ($creators->firstWhere('id', (int) $creator) ?? null) : null;
    $creatorRoles = ['admin' => 'مدیر', 'manager' => 'مدیر', 'agent' => 'نماینده', 'sub_agent' => 'زیرنماینده'];
    $missing = $summary['missing'] ?? [];
    $hasQuote = (bool) ($summary['has_quote'] ?? false);
    $total = (float) ($summary['total'] ?? 0);
    $ready = (bool) ($progress['ready'] ?? false);
    $showWallet = $showWallet ?? false;
    $serverReviewLabel = ! filled($service_group)
        ? 'انتخاب نشده'
        : ($protocolMeta && $protocolMeta['needs_server']
            ? ($summary['server'] ?? 'انتخاب نشده')
            : ($service_group === 'v2ray' ? 'تخصیص خودکار V2Ray' : 'شبکه رادیوس (خودکار)'));
    $stepSummaries = [
        1 => filled($service_group) ? ($protocolMeta['name'] ?? $service_group) : 'انتخاب نشده',
        2 => $creationType === 'bulk'
            ? 'نام کاربری و رمز برای هر اکانت خودکار'
            : (filled($username) ? ($username . (($summary['server'] ?? null) ? ' · ' . $summary['server'] : '')) : 'نام کاربری و رمز وارد نشده'),
        3 => filled($group_id)
            ? (($selectedPlan['name'] ?? 'تعرفه') . ' · ' . ($summary['target'] ?? '—'))
            : 'تعرفه و تحویل انتخاب نشده',
    ];
@endphp

<div class="acct-layout">
    <div class="acct-main">
        <details class="acct-mobile-summary" @if ($ready) data-ready="true" @endif>
            <summary>
                <x-ui.icon name="wallet" />
                <span>خلاصه اکانت</span>
                <span class="acct-mobile-total">
                    @if ($hasQuote)
                        {{ number_format($total) }} <small>تومان</small>
                    @else
                        —
                    @endif
                </span>
                <x-ui.icon name="chevron" class="acct-chevron w-4 h-4" />
            </summary>
            <x-account-creation.summary :summary="$summary" :role="$role" :show-wallet="$showWallet" :cta="false" :is-submitting="$isSubmitting" />
        </details>

        <form wire:submit.prevent="submitAccount" novalidate class="grid gap-4">
            @if ($errors->any())
                <div class="commerce-alert commerce-alert-error" role="alert">
                    <x-ui.icon name="alert" />
                    <div>
                        <strong>صدور انجام نشد؛ موارد زیر را بررسی کنید:</strong>
                        <ul class="mt-1 grid list-disc gap-0.5 ps-4">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <x-account-creation.step :number="1" title="نوع سرویس"
                                     description="سرویس موردنظر را انتخاب کنید؛ فقط تنظیمات همان سرویس نمایش داده می‌شود."
                                     :state="$steps[1]" :error-keys="['service_group']"
                                     :open="$activeStep === 1" :summary="$stepSummaries[1]">
                <x-account-creation.protocol-selector :options="$protocolOptions" :selected="$service_group"
                                                        :pending="$pendingProtocol" :disabled="$isSubmitting" />
                @if ($protocolMeta)
                    <div class="acct-note">
                        <x-ui.icon :name="$protocolMeta['icon']" />
                        <div>
                            <strong>{{ $protocolMeta['name'] }}</strong>
                            {{ $protocolMeta['description'] }}
                        </div>
                    </div>
                @endif
                <x-account-creation.step-actions :step="1" :state="$steps[1]" />
            </x-account-creation.step>

            <x-account-creation.step :number="2" title="مشخصات اتصال"
                                     :description="$service_group === 'wireguard' ? 'سرور وایرگارد و مشخصات ورود را مشخص کنید.' : 'نام کاربری و رمز اتصال L2TP/OpenVPN را مشخص کنید.'"
                                     :state="$steps[2]" :error-keys="['username', 'password', 'wg_server_id']"
                                     :open="$activeStep === 2" :summary="$stepSummaries[2]">
                @if ($service_group === 'wireguard')
                    <x-account-creation.server-selector :servers="$servers" :selected="$wg_server_id" />
                @else
                    <div class="acct-note">
                        <x-ui.icon name="globe" />
                        <div>
                            <strong>اتصال از طریق شبکه (بدون انتخاب سرور)</strong>
                            اکانت روی شبکه رادیوس فعال می‌شود؛ با همین نام کاربری و رمز می‌توانید به سرورهای فعال متصل شوید. کانفیگ جداگانه‌ای لازم نیست.
                        </div>
                    </div>
                    @if (count($radiusHosts) > 0)
                        <details class="acct-connection-list">
                            <summary>
                                مشاهده سرورهای فعال {{ $protocolMeta['name'] ?? '' }} ({{ number_format(count($radiusHosts)) }})
                                <x-ui.icon name="chevron" class="w-3 h-3" />
                            </summary>
                            <ul>
                                @foreach ($radiusHosts as $host)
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
                        </details>
                    @endif
                @endif

                @if ($creationType === 'single')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="commerce-field">
                            <label for="acct-username">نام کاربری <span class="commerce-optional">حروف انگلیسی، عدد، - و _</span></label>
                            <div class="flex gap-2">
                                <input id="acct-username" type="text" dir="ltr" maxlength="20" autocomplete="off" spellcheck="false"
                                       wire:model="username"
                                       @class(['commerce-input', 'flex-1', 'is-invalid' => $errors->has('username')])
                                       aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}" aria-describedby="acct-username-error"
                                       placeholder="user_1024">
                                <button type="button" wire:click="generateRandomCredentials"
                                        class="commerce-button commerce-button-secondary shrink-0" title="تولید نام کاربری و رمز تصادفی">
                                    <x-ui.icon name="refresh" />
                                    <span class="hidden sm:inline">تولید</span>
                                </button>
                            </div>
                            @error('username')
                                <p class="commerce-field-error" id="acct-username-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="commerce-field">
                            <label for="acct-password">کلمه عبور <span class="commerce-optional">حداقل ۴ کاراکتر</span></label>
                            <div class="flex gap-2" x-data="{ show: false }">
                                <input id="acct-password" :type="show ? 'text' : 'password'" dir="ltr" autocomplete="new-password"
                                       wire:model="password"
                                       @class(['commerce-input', 'flex-1', 'is-invalid' => $errors->has('password')])
                                       aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" aria-describedby="acct-password-error"
                                       placeholder="••••••">
                                <button type="button" @click="show = !show" class="commerce-button commerce-button-secondary shrink-0 px-3"
                                        :aria-label="show ? 'پنهان کردن رمز' : 'نمایش رمز'">
                                    <x-ui.icon name="eye" x-show="!show" />
                                    <x-ui.icon name="eye-off" x-show="show" x-cloak />
                                </button>
                            </div>
                            @error('password')
                                <p class="commerce-field-error" id="acct-password-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <p class="acct-hint">
                        @if ($service_group === 'wireguard')
                            نام کاربری و رمز برای ساخت اکانت و نام‌گذاری کانفیگ وایرگارد استفاده می‌شوند. با دکمه «تولید» می‌توانید مقادیر تصادفی بگیرید.
                        @else
                            همین نام کاربری و رمز را در دستگاه یا کلاینت L2TP/OpenVPN خود وارد کنید.
                        @endif
                    </p>
                @else
                    <div class="acct-note">
                        <x-ui.icon name="sparkles" />
                        <div>
                            <strong>نام کاربری و رمز خودکار</strong>
                            برای هر اکانت به‌صورت یکتا تولید می‌شود. با پیشوند زیر می‌توانید نام کاربری‌ها را دسته‌بندی کنید.
                        </div>
                    </div>
                @endif
                <x-account-creation.step-actions :step="2" :state="$steps[2]" />
            </x-account-creation.step>

            <x-account-creation.step :number="3" title="تعرفه و تحویل"
                                     description="تعرفه را انتخاب کنید و مشخص کنید اکانت به چه کسی تعلق بگیرد."
                                     :state="$steps[3]"
                                     :error-keys="['group_id', 'customer_id', 'newCustomerName', 'newCustomerPhone', 'newCustomerEmail', 'bulkCount', 'prefix', 'creator']"
                                     :open="$activeStep === 3" :summary="$stepSummaries[3]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold text-zinc-200">حالت صدور</p>
                        <p class="acct-hint">یک اکانت برای مشتری یا چند اکانت برای فروش</p>
                    </div>
                    <div class="acct-mode" role="group" aria-label="حالت صدور">
                        <button type="button" wire:click="setCreationType('single')" aria-pressed="{{ $creationType === 'single' ? 'true' : 'false' }}">
                            <x-ui.icon name="users" class="w-3.5 h-3.5" /> تکی
                        </button>
                        <button type="button" wire:click="setCreationType('bulk')" aria-pressed="{{ $creationType === 'bulk' ? 'true' : 'false' }}">
                            <x-ui.icon name="copy" class="w-3.5 h-3.5" /> گروهی
                        </button>
                    </div>
                </div>

                <x-account-creation.plan-selector :plans="$planCards" :selected="$group_id"
                                                  :price-label="$isAdmin ? 'هزینه برای نماینده' : 'هزینه برای شما'"
                                                  :empty-hint="$protocolMeta ? ('تعرفه‌های سازگار با ' . $protocolMeta['name'] . ' نمایش داده می‌شوند.') : ''"
                                                  :tab="$planTab" :tab-counts="$planTabCounts" />

                @if ($selectedPlan)
                    <div class="grid gap-2">
                        <p class="text-[10px] font-bold text-zinc-300">محدودیت‌های این تعرفه</p>
                        <x-account-creation.plan-facts :facts="$selectedPlan['facts']" />
                        <p class="acct-hint">حجم، مدت اعتبار و محدودیت اتصال مستقیماً از همین تعرفه روی اکانت اعمال می‌شود.</p>
                    </div>
                @endif

                @if ($creationType === 'single')
                    <x-account-creation.customer-selector :options="$customerOptions" :selected-label="$customerLabel"
                                                          :selected="$customer_id" :show-new="(string) $customer_id === 'new'"
                                                          :search="$customerSearch" :limit="$customerLimit" />
                @else
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="commerce-field">
                            <label for="acct-bulk-count">تعداد اکانت <span class="commerce-optional">بین ۲ تا ۱۰۰</span></label>
                            <input id="acct-bulk-count" type="number" min="2" max="100" dir="ltr" inputmode="numeric"
                                   wire:model="bulkCount"
                                   @class(['commerce-input', 'is-invalid' => $errors->has('bulkCount')])
                                   aria-invalid="{{ $errors->has('bulkCount') ? 'true' : 'false' }}">
                            @error('bulkCount')
                                <p class="commerce-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="commerce-field">
                            <label for="acct-prefix">پیشوند نام کاربری <span class="commerce-optional">اختیاری</span></label>
                            <input id="acct-prefix" type="text" dir="ltr" maxlength="10" wire:model="prefix"
                                   @class(['commerce-input', 'is-invalid' => $errors->has('prefix')])
                                   placeholder="vip_">
                            @error('prefix')
                                <p class="commerce-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    <div class="acct-note">
                        <x-ui.icon name="users" />
                        <div>
                            <strong>تحویل به آرشیو شما</strong>
                            اکانت‌های گروهی در آرشیو اکانت‌های شما ذخیره می‌شوند و از لیست اکانت‌ها قابل مدیریت هستند.
                        </div>
                    </div>
                @endif

            @if ($isAdmin)
                <x-account-creation.advanced-settings title="تنظیمات پیشرفته" :badge="$creatorUser?->name" :open="$errors->has('creator')">
                    <div class="commerce-field">
                        <label for="acct-creator">نماینده مالک اکانت</label>
                        <select id="acct-creator" wire:model.live="creator"
                                @class(['commerce-input', 'is-invalid' => $errors->has('creator')])>

                            @foreach ($creators as $creatorOption)
                                <option value="{{ $creatorOption->id }}">
                                    {{ $creatorOption->name }} ({{ $creatorRoles[$creatorOption->role] ?? $creatorOption->role }})
                                </option>
                            @endforeach
                        </select>
                        <p class="commerce-hint">مالکیت اکانت، قیمت خرید و کسر هزینه به این کاربر وابسته است.</p>
                        @error('creator')
                            <p class="commerce-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="grid gap-2">
                        <label class="acct-toggle-row" for="acct-pay-agent">
                            <div>
                                <strong>کسر هزینه از کیف پول نماینده</strong>
                                <small>هزینه خرید از کیف پول نماینده مالک کسر می‌شود.</small>
                            </div>
                            <input id="acct-pay-agent" type="checkbox" wire:model.live="payFromAgentWallet" class="sr-only">
                            <span class="acct-switch" aria-hidden="true"></span>
                        </label>
                        @if ($creationType === 'single')
                            <label class="acct-toggle-row" for="acct-pay-user">
                                <div>
                                    <strong>کسر هزینه از کیف پول مشتری</strong>
                                    <small>برای مشتری جدید معمولاً موجودی صفر است؛ در این حالت خاموش بماند.</small>
                                </div>
                                <input id="acct-pay-user" type="checkbox" wire:model.live="payFromUserWallet" class="sr-only">
                                <span class="acct-switch" aria-hidden="true"></span>
                            </label>
                        @endif
                    </div>
                    @if ($payFromAgentWallet || ($creationType === 'single' && $payFromUserWallet))
                        <div class="acct-note is-warning">
                            <x-ui.icon name="alert" />
                            <div>قبل از ساخت مطمئن شوید کیف پول کاربران انتخاب‌شده موجودی کافی دارد؛ در غیر این صورت سیستم عملیات را متوقف می‌کند.</div>
                        </div>
                    @endif
                </x-account-creation.advanced-settings>
            @endif

                <x-account-creation.step-actions :step="3" :state="$steps[3]" />
            </x-account-creation.step>

            <x-account-creation.step :number="4" title="بررسی نهایی"
                                     description="اطلاعات را یک بار مرور کنید؛ همه بخش‌ها بدون شروع مجدد قابل ویرایش هستند."
                                     :state="$steps[4]" :error-keys="[]" :open="$activeStep === 4">
                <div class="acct-review">
                    <div class="acct-review-grid">
                        <div class="acct-review-item">
                            <span>نوع سرویس</span>
                            <strong class="{{ $protocolMeta ? '' : 'is-muted' }}">{{ $protocolMeta['name'] ?? 'انتخاب نشده' }}</strong>
                        </div>
                        <div class="acct-review-item">
                            <span>نام کاربری</span>
                            <strong class="{{ $creationType === 'bulk' || $username ? '' : 'is-muted' }}" dir="ltr">
                                {{ $creationType === 'bulk' ? 'برای هر اکانت خودکار' : ($username ?: 'وارد نشده') }}
                            </strong>
                        </div>
                        <div class="acct-review-item">
                            <span>سرور</span>
                            <strong>{{ $serverReviewLabel }}</strong>
                        </div>
                        <div class="acct-review-item">
                            <span>تعرفه</span>
                            <strong class="{{ $selectedPlan ? '' : 'is-muted' }}">{{ $selectedPlan['name'] ?? 'انتخاب نشده' }}</strong>
                        </div>
                        <div class="acct-review-item">
                            <span>حجم ترافیک</span>
                            <strong>{{ $selectedPlan['facts']['volume'] ?? '—' }}</strong>
                        </div>
                        <div class="acct-review-item">
                            <span>مدت اعتبار</span>
                            <strong>{{ $selectedPlan['facts']['duration'] ?? '—' }}</strong>
                        </div>
                        <div class="acct-review-item">
                            <span>{{ $creationType === 'bulk' ? 'تعداد اکانت' : 'تحویل به' }}</span>
                            <strong>{{ $creationType === 'bulk' ? number_format($bulkCount) . ' اکانت' : $customerLabel }}</strong>
                        </div>
                        @if ($isAdmin)
                            <div class="acct-review-item">
                                <span>مالک اکانت</span>
                                <strong>{{ $creatorUser?->name ?? 'انتخاب نشده' }}</strong>
                            </div>
                            <div class="acct-review-item">
                                <span>پرداخت</span>
                                <strong>
                                    {{ $payFromAgentWallet ? 'کسر از نماینده' : 'بدون کسر از نماینده' }}
                                    @if ($creationType === 'single' && $payFromUserWallet)
                                        · از مشتری
                                    @endif
                                </strong>
                            </div>
                        @else
                            <div class="acct-review-item">
                                <span>پرداخت</span>
                                <strong>از کیف پول شما</strong>
                            </div>
                            <div class="acct-review-item">
                                <span>موجودی کیف پول</span>
                                <strong>{{ isset($balance) ? number_format($balance) . ' تومان' : '—' }}</strong>
                            </div>
                        @endif
                    </div>

                    @if (count($missing) > 0)
                        <div class="acct-note is-warning">
                            <x-ui.icon name="alert" />
                            <div>
                                <strong>برای ساخت، این موارد را تکمیل کنید</strong>
                                <div class="acct-review-missing mt-1">
                                    @foreach ($missing as $item)
                                        <button type="button" wire:click="goToStep({{ $item['step'] }})">
                                            <span>• {{ $item['text'] }}</span>
                                            <span>رفتن به بخش</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif

                    <div class="acct-review-total">
                        <span>{{ $summary['total_label'] ?? 'هزینه نهایی' }}</span>
                        <b>
                            @if ($hasQuote)
                                {{ number_format($total) }} <small>تومان</small>
                            @else
                                پس از انتخاب تعرفه
                            @endif
                        </b>
                    </div>

                    <button type="submit" wire:loading.attr="disabled" wire:target="submitAccount"
                            class="commerce-button w-full" style="min-height: 50px;" @disabled($isSubmitting || app(\App\Services\AccountInventory::class)->remaining() === 0)>
                        <span wire:loading.remove wire:target="submitAccount" class="inline-flex items-center gap-2">
                            <x-ui.icon name="check" /> {{ $submitLabel }}
                        </span>
                        <span wire:loading wire:target="submitAccount">در حال ساخت اکانت…</span>
                    </button>
                    <p class="acct-hint text-center">
                        با ثبت این فرم، اکانت روی سیستم ساخته می‌شود و مشخصات اتصال بلافاصله نمایش داده خواهد شد.
                    </p>
                </div>
            </x-account-creation.step>
        </form>
    </div>

    <aside class="acct-aside">
        <div class="grid gap-3">
            <x-account-creation.summary :summary="$summary" :role="$role" :show-wallet="$showWallet" :is-submitting="$isSubmitting" />
            <div class="acct-note">
                <x-ui.icon name="shield" />
                <div>
                    <strong>ساخت امن و قابل پیگیری</strong>
                    قیمت، موجودی و سطح دسترسی همین لحظه توسط سیستم کنترل می‌شود. پس از ساخت می‌توانید مشخصات را کپی کنید یا کانفیگ را دانلود کنید.
                </div>
            </div>
        </div>
    </aside>
</div>

<div class="acct-mobile-cta" role="region" aria-label="اقدام اصلی ساخت اکانت">
    <div class="acct-mobile-cta-price">
        <span>هزینه نهایی</span>
        <b>
            @if ($hasQuote)
                {{ number_format($total) }} <small>تومان</small>
            @else
                —
            @endif
        </b>
    </div>
    <button type="button" wire:click="primaryAction" wire:loading.attr="disabled" wire:target="primaryAction"
            class="commerce-button" @disabled($isSubmitting || app(\App\Services\AccountInventory::class)->remaining() === 0)>
        <span wire:loading.remove wire:target="primaryAction">{{ $ready ? 'ساخت اکانت' : 'بررسی و تکمیل' }}</span>
        <span wire:loading wire:target="primaryAction">در حال ساخت…</span>
    </button>
</div>
