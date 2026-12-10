<!DOCTYPE html>
<html lang="fa" dir="rtl" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>دسترسی غیرمجاز | پنل مدیریت</title>
    @vite(['resources/css/app.css'])
</head>
<body class="ui-shell bg-zinc-950 text-zinc-200 antialiased font-sans">
<main class="grid min-h-screen place-items-center p-6">
    <section class="w-full max-w-md rounded-3xl border border-zinc-800 bg-[#0e1829] p-8 text-center shadow-2xl">
        <span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl border border-rose-500/25 bg-rose-500/10 text-rose-400">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 3 3 8l9 5 9-5-9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/>
            </svg>
        </span>
        <p class="mt-6 text-xs font-bold tracking-[0.3em] text-rose-400">خطای دسترسی</p>
        <h1 class="mt-2 text-2xl font-black text-white">اجازه ورود به این بخش را ندارید</h1>
        <p class="mt-3 text-sm leading-7 text-zinc-400">
            حساب شما به این صفحه دسترسی ندارد. اگر فکر می‌کنید اشتباهی رخ داده است، با مدیر سیستم تماس بگیرید.
        </p>
        <div class="mt-7 flex flex-col gap-2 sm:flex-row sm:justify-center">
            @auth
                <a href="{{ url('/dashboard') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-600 px-5 text-sm font-bold text-white transition hover:bg-brand-500">بازگشت به داشبورد</a>
            @else
                <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-600 px-5 text-sm font-bold text-white transition hover:bg-brand-500">ورود به حساب</a>
            @endauth
            <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-zinc-700 px-5 text-sm font-bold text-zinc-300 transition hover:bg-zinc-800">صفحه اصلی</a>
        </div>
    </section>
</main>
</body>
</html>
