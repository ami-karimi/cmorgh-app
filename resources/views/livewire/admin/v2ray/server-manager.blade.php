<div>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">سرورهای V2Ray (3x-ui)</h1>
            <p class="text-xs text-zinc-500 mt-1">هر سرور یک نمونه مستقل 3x-ui است؛ اعتبارنامه‌ها رمزنگاری‌شده ذخیره می‌شوند و هرگز به کاربر نمایش داده نمی‌شوند.</p>
        </div>
        @if(!$isFormOpen)
            <button wire:click="openForm" class="inline-flex items-center gap-2 px-5 py-3 bg-gradient-to-r from-brand-600 to-brand-600 hover:from-brand-500 hover:to-brand-500 text-white font-bold text-sm rounded-xl shadow-lg transition-all">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                افزودن سرور 3x-ui
            </button>
        @endif
    </div>

    @if (session()->has('message'))
        <div class="p-4 mb-6 text-sm text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 rounded-xl font-medium">{{ session('message') }}</div>
    @endif

    @foreach($testResults as $serverId => $result)
        <div class="p-4 mb-3 text-sm rounded-xl border font-medium {{ $result['ok'] ? 'text-emerald-400 bg-emerald-500/10 border-emerald-500/20' : 'text-red-400 bg-red-500/10 border-red-500/20' }}">
            <div class="flex items-center justify-between gap-3">
                <span>سرور #{{ $serverId }} — {{ $result['message'] }}</span>
                <span class="text-[11px] text-zinc-400" dir="ltr">{{ $result['at'] }}</span>
            </div>
            @if($result['ok'])
                <div class="mt-2 flex flex-wrap gap-2 text-[11px]">
                    <span class="px-2 py-1 rounded-lg bg-zinc-900 border border-zinc-800">نسخه: <b dir="ltr">{{ $result['version'] ?: 'نامشخص' }}</b></span>
                    <span class="px-2 py-1 rounded-lg bg-zinc-900 border border-zinc-800">API کلاینت: <b>{{ $result['legacy'] ? 'نسخه قدیمی (inbounds)' : 'مدرن' }}</b></span>
                </div>
            @endif
        </div>
    @endforeach

    <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">سرور</th>
                        <th class="text-right px-4 py-3 font-bold">آدرس API</th>
                        <th class="text-right px-4 py-3 font-bold">نسخه</th>
                        <th class="text-right px-4 py-3 font-bold">Inbound</th>
                        <th class="text-right px-4 py-3 font-bold">سرویس فعال</th>
                        <th class="text-right px-4 py-3 font-bold">وضعیت</th>
                        <th class="text-right px-4 py-3 font-bold">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($servers as $server)
                        <tr class="hover:bg-zinc-900/40 transition-colors">
                            <td class="px-4 py-4">
                                <div class="font-bold text-white">{{ $server->name }}</div>
                                <div class="text-[11px] text-zinc-500 mt-0.5">
                                    {{ $server->region ?: 'بدون منطقه' }}
                                    @if($server->is_saleable)<span class="text-emerald-500"> • قابل فروش</span>@else<span class="text-zinc-500"> • فروش بسته</span>@endif
                                </div>
                            </td>
                            <td class="px-4 py-4 text-zinc-400 text-xs font-mono" dir="ltr">{{ $server->apiBaseUrl() }}</td>
                            <td class="px-4 py-4 text-zinc-300 text-xs" dir="ltr">{{ $server->version ?: '—' }}</td>
                            <td class="px-4 py-4 text-zinc-300">{{ $server->inbounds_count }}</td>
                            <td class="px-4 py-4 text-zinc-300">{{ $server->clients_count }}</td>
                            <td class="px-4 py-4">
                                @if($server->is_enabled)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">فعال</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-zinc-800 text-zinc-400 border border-zinc-700">غیرفعال</span>
                                @endif
                                @if($server->last_error)
                                    <div class="text-[10px] text-red-400 mt-1 max-w-[180px] truncate" title="{{ $server->last_error }}">{{ $server->last_error }}</div>
                                @elseif($server->last_ok_at)
                                    <div class="text-[10px] text-zinc-500 mt-1">آخرین اتصال: {{ $server->last_ok_at->diffForHumans() }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button wire:click="testConnection({{ $server->id }})" wire:loading.attr="disabled" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-brand-500/10 text-brand-400 border border-brand-500/30 hover:bg-brand-500/20 transition">
                                        <span wire:loading.remove wire:target="testConnection({{ $server->id }})">تست اتصال</span>
                                        <span wire:loading wire:target="testConnection({{ $server->id }})">در حال تست…</span>
                                    </button>
                                    <a href="{{ route('admin.v2ray.inbounds', $server->id) }}" wire:navigate class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">Inboundها</a>
                                    <button wire:click="edit({{ $server->id }})" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">ویرایش</button>
                                    <button wire:click="toggleEnabled({{ $server->id }})" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">{{ $server->is_enabled ? 'غیرفعال' : 'فعال' }}</button>
                                    <button wire:click="delete({{ $server->id }})" wire:confirm="سرور {{ $server->name }} حذف شود؟" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-red-500/10 text-red-400 border border-red-500/30 hover:bg-red-500/20 transition">حذف</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-16 text-center text-zinc-500">
                                هنوز سرور 3x-ui ثبت نشده است. با دکمه «افزودن سرور» شروع کنید.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($isFormOpen)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/70 backdrop-blur-sm">
            <div class="relative w-full max-w-3xl bg-zinc-950 border border-zinc-800/80 rounded-2xl shadow-2xl flex flex-col max-h-[95vh] overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-zinc-800/80 bg-zinc-900/50">
                    <h2 class="text-lg font-bold text-white">{{ $serverId ? 'ویرایش سرور 3x-ui' : 'افزودن سرور 3x-ui' }}</h2>
                    <button wire:click="$set('isFormOpen', false)" class="p-2 text-zinc-500 hover:text-red-500 hover:bg-red-500/10 rounded-xl transition-colors" aria-label="بستن">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <div class="p-6 overflow-y-auto">
                    <form wire:submit.prevent="save" class="space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">نام سرور</label>
                                <input wire:model="name" type="text" placeholder="مثلا: آلمان ۱" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 focus:ring-1 focus:ring-brand-500">
                                @error('name') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">آدرس پنل (Base URL)</label>
                                <input wire:model="base_url" type="text" dir="ltr" placeholder="https://panel.example.com:2053" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 font-mono focus:ring-1 focus:ring-brand-500">
                                @error('base_url') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">Base Path پنل (اختیاری)</label>
                                <input wire:model="panel_path" type="text" dir="ltr" placeholder="مثلا xui (پیش‌فرض خالی)" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 font-mono focus:ring-1 focus:ring-brand-500">
                                <p class="text-[10px] text-zinc-500 mt-1">مقدار تنظیم <span dir="ltr">webBasePath</span> در پنل؛ معمولاً خالی است.</p>
                                @error('panel_path') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">منطقه / لوکیشن</label>
                                <input wire:model="region" type="text" placeholder="مثلا Germany" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 focus:ring-1 focus:ring-brand-500">
                            </div>
                        </div>

                        <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4">
                            <div class="flex items-center justify-between gap-3 mb-4">
                                <div>
                                    <h3 class="text-sm font-bold text-white">روش احراز هویت</h3>
                                    <p class="text-[11px] text-zinc-500 mt-0.5">توکن API امن‌تر و پایدارتر است؛ حالت نشست با همه نسخه‌ها کار می‌کند.</p>
                                </div>
                                <select wire:model.live="auth_mode" class="bg-zinc-950 border border-zinc-800 rounded-xl text-white text-sm p-2.5">
                                    <option value="session">نام کاربری / رمز</option>
                                    <option value="token">توکن API (Bearer)</option>
                                </select>
                            </div>

                            @if($auth_mode === 'session')
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-bold text-zinc-400 mb-2">نام کاربری پنل</label>
                                        <input wire:model="username" type="text" dir="ltr" autocomplete="off" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-white p-3 font-mono">
                                        @error('username') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-zinc-400 mb-2">رمز عبور {{ $serverId ? '(برای تغییر وارد کنید)' : '' }}</label>
                                        <input wire:model="password" type="password" dir="ltr" autocomplete="new-password" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-white p-3 font-mono">
                                        @error('password') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                            @else
                                <div>
                                    <label class="block text-xs font-bold text-zinc-400 mb-2">توکن API {{ $serverId ? '(برای تغییر وارد کنید)' : '' }}</label>
                                    <input wire:model="api_token" type="password" dir="ltr" autocomplete="new-password" placeholder="توکن ۴۸ کاراکتری از تنظیمات 3x-ui" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-white p-3 font-mono">
                                    <p class="text-[10px] text-zinc-500 mt-1">ساخت توکن: تنظیمات پنل ← API Tokens ← ایجاد با دسترسی admin.</p>
                                    @error('api_token') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">حداکثر سرویس (ظرفیت)</label>
                                <input wire:model="capacity" type="number" min="0" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3">
                                <p class="text-[10px] text-zinc-500 mt-1">۰ = نامحدود</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">اولویت فروش</label>
                                <input wire:model="priority" type="number" min="0" max="9999" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3">
                                <p class="text-[10px] text-zinc-500 mt-1">عدد کمتر = انتخاب زودتر</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">Timeout (ثانیه)</label>
                                <input wire:model="timeout" type="number" min="3" max="60" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">توضیح داخلی</label>
                            <textarea wire:model="note" rows="2" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3"></textarea>
                        </div>

                        <div class="flex flex-wrap items-center gap-5">
                            <label class="flex items-center gap-2 text-sm font-bold text-zinc-300 cursor-pointer">
                                <input type="checkbox" wire:model="verify_tls" class="rounded border-zinc-700 bg-zinc-950 text-brand-500 focus:ring-brand-500 w-5 h-5">
                                بررسی گواهی TLS
                            </label>
                            <label class="flex items-center gap-2 text-sm font-bold text-zinc-300 cursor-pointer">
                                <input type="checkbox" wire:model="is_enabled" class="rounded border-zinc-700 bg-zinc-950 text-emerald-500 focus:ring-emerald-500 w-5 h-5">
                                سرور فعال است
                            </label>
                            <label class="flex items-center gap-2 text-sm font-bold text-zinc-300 cursor-pointer">
                                <input type="checkbox" wire:model="is_saleable" class="rounded border-zinc-700 bg-zinc-950 text-brand-500 focus:ring-brand-500 w-5 h-5">
                                قابل فروش
                            </label>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-2 border-t border-zinc-800/60">
                            <button type="button" wire:click="$set('isFormOpen', false)" class="px-5 py-2.5 text-sm font-bold text-zinc-400 hover:text-white bg-zinc-900 border border-zinc-800 rounded-xl transition">انصراف</button>
                            <button type="submit" wire:loading.attr="disabled" class="px-6 py-2.5 text-sm font-bold text-white bg-brand-600 hover:bg-brand-500 rounded-xl transition shadow-lg disabled:opacity-60">
                                <span wire:loading.remove wire:target="save">ذخیره سرور</span>
                                <span wire:loading wire:target="save">در حال ذخیره…</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
