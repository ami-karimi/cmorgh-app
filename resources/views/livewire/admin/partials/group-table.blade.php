<div class="overflow-x-auto rounded-2xl border border-zinc-800 bg-zinc-900/40">
    <table class="w-full text-right text-xs whitespace-nowrap">
        <thead class="bg-zinc-950/70 text-zinc-400 border-b border-zinc-800">
            <tr>
                <th scope="col" class="p-4">نام پلن / شناسه</th>
                <th scope="col" class="p-4">پروتکل</th>
                <th scope="col" class="p-4">حجم / اعتبار</th>
                <th scope="col" class="p-4">اتصال همزمان</th>
                <th scope="col" class="p-4">قیمت فروش / نماینده (تومان)</th>
                <th scope="col" class="p-4">تعداد اکانت‌ها</th>
                <th scope="col" class="p-4">وضعیت</th>
                <th scope="col" class="p-4">عملیات</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-zinc-800/60 text-zinc-300">
            @forelse($groups as $group)
                <tr wire:key="group-row-{{ $group->id }}" class="hover:bg-zinc-800/30">
                    <td class="p-4"><span class="font-bold text-white">{{ $group->name }}</span><span class="block text-zinc-500 mt-1">#{{ $group->id }}</span></td>
                    <td class="p-4">{{ $group->serviceGroupLabel() }}</td>
                    <td class="p-4">{{ $group->volumeLabel() }}<span class="block text-zinc-500 mt-1">{{ $group->durationLabel() }}</span></td>
                    <td class="p-4">{{ number_format($group->multi_login) }}</td>
                    <td class="p-4">{{ number_format($group->price) }}<span class="block text-emerald-400 mt-1">{{ number_format($group->price_reseler) }}</span></td>
                    <td class="p-4 font-bold text-brand-400">{{ number_format($group->accounts_count) }}</td>
                    <td class="p-4"><button type="button" wire:click="toggleStatus({{ $group->id }})" aria-label="تغییر وضعیت {{ $group->name }}" class="px-2.5 py-1.5 rounded-lg {{ $group->is_enabled ? 'bg-emerald-500/10 text-emerald-400' : 'bg-zinc-800 text-zinc-400' }}">{{ $group->is_enabled ? 'فعال' : 'غیرفعال' }}</button></td>
                    <td class="p-4">
                        <div class="flex gap-2">
                            <button type="button" wire:click="edit({{ $group->id }})" class="px-3 py-2 bg-zinc-800 text-zinc-300 hover:text-brand-400 rounded-lg">ویرایش</button>
                            <button type="button" wire:click="delete({{ $group->id }})" wire:confirm="گروه «{{ $group->name }}» حذف شود؟ این عملیات قابل بازگشت نیست." wire:loading.attr="disabled" wire:target="delete" class="px-3 py-2 bg-red-500/10 text-red-400 hover:bg-red-500/20 rounded-lg disabled:opacity-50">حذف</button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-10 text-center text-zinc-500">هیچ پلنی با این شرایط پیدا نشد.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
