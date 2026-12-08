@props(["name" => null])

<svg {{ $attributes->merge([
    "viewBox" => "0 0 24 24",
    "fill" => "none",
    "stroke" => "currentColor",
    "stroke-width" => "1.8",
    "stroke-linecap" => "round",
    "stroke-linejoin" => "round",
    "aria-hidden" => "true",
]) }}>
    @switch($name)
        @case("support")
            <path d="M4 13a8 8 0 0 1 16 0"/>
            <path d="M4 13v4a2 2 0 0 0 2 2h1v-6H4"/>
            <path d="M20 13v4a2 2 0 0 1-2 2h-1v-6h2"/>
            <path d="M9 21h6"/>
            @break

        @case("chat")
            <path d="M21 11.5a8.4 8.4 0 0 1-8.5 8.4 9 9 0 0 1-3.2-.6L4 21l1.7-4.4A8.4 8.4 0 1 1 21 11.5Z"/>
            @break

        @case("faq")
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/>
            <path d="M14 2v6h6"/>
            <path d="M9.5 13a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.4v.3"/>
            <path d="M12 19h.01"/>
            @break

        @case("category")
            <path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/>
            <circle cx="7.5" cy="7.5" r="1.4"/>
            @break

        @case("search")
            <circle cx="11" cy="11" r="7"/>
            <path d="m20 20-3.5-3.5"/>
            @break

        @case("filter")
            <path d="M3 5h18l-7 8v5l-4 2v-7L3 5Z"/>
            @break

        @case("send")
            <path d="m22 2-7 20-4-9-9-4Z"/>
            <path d="M22 2 11 13"/>
            @break

        @case("more")
            <circle cx="12" cy="5" r="1.2" fill="currentColor" stroke="none"/>
            <circle cx="12" cy="12" r="1.2" fill="currentColor" stroke="none"/>
            <circle cx="12" cy="19" r="1.2" fill="currentColor" stroke="none"/>
            @break

        @case("arrow-right")
            <path d="M5 12h14"/>
            <path d="m13 6 6 6-6 6"/>
            @break

        @case("plus")
            <path d="M12 5v14"/>
            <path d="M5 12h14"/>
            @break

        @case("edit")
            <path d="M12 20h9"/>
            <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
            @break

        @case("trash")
            <path d="M3 6h18"/>
            <path d="M8 6V4h8v2"/>
            <path d="M19 6l-1 14H6L5 6"/>
            <path d="M10 11v6"/>
            <path d="M14 11v6"/>
            @break

        @case("eye")
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>
            @break

        @case("eye-off")
            <path d="m3 3 18 18"/>
            <path d="M10.6 5.2A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.2 4.2"/>
            <path d="M6.2 6.2A17.2 17.2 0 0 0 2 12s3.5 7 10 7a10.7 10.7 0 0 0 4-.8"/>
            <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
            @break

        @case("close")
            <path d="M18 6 6 18"/>
            <path d="m6 6 12 12"/>
            @break

        @case("check")
            <path d="m5 13 4 4L19 7"/>
            @break

        @case("checks")
            <path d="m1 12 4.5 4.5L15 7"/>
            <path d="m8 16.5 2 2L21 8"/>
            @break

        @case("paperclip")
            <path d="m21.4 11.6-8.8 8.8a6 6 0 0 1-8.5-8.5l8.8-8.8a4 4 0 0 1 5.7 5.7l-8.8 8.8a2 2 0 0 1-2.8-2.8l8-8"/>
            @break

        @case("lock")
            <rect x="4" y="10" width="16" height="10" rx="2"/>
            <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
            @break

        @case("bolt")
            <path d="M13 2 3 14h8l-1 8 10-12h-8l1-8Z"/>
            @break

        @case("chevron-left")
            <path d="m15 18-6-6 6-6"/>
            @break

        @case("chevron-right")
            <path d="m9 18 6-6-6-6"/>
            @break

        @case("inbox")
            <rect x="3" y="4" width="18" height="16" rx="3"/>
            <path d="M7 9h10"/>
            <path d="M7 13h6"/>
            @break

        @case("alert")
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 8v5"/>
            <path d="M12 17h.01"/>
            @break

        @case("user")
            <circle cx="12" cy="8" r="4"/>
            <path d="M4 21a8 8 0 0 1 16 0"/>
            @break

        @default
            <circle cx="12" cy="12" r="9"/>
    @endswitch
</svg>
