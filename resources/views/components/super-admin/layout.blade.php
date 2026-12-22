@props(['title', 'eyebrow' => 'Platform', 'subtitle' => null, 'back' => null, 'actions' => null])
@php($admin = auth('super_admin')->user())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ \App\Enums\ThemePreference::fromRequest(request())->value }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Inventra Platform</title>
    @vite(['resources/css/super-admin.css'])
</head>
<body class="sa-body">
<div class="sa-shell">
    <aside class="sa-rail">
        <div class="sa-brand"><img src="{{ asset('images/figma/auth-logo-mark.png') }}" alt=""><strong>inventra</strong><span class="sa-badge">Platform</span></div>
        @include('super-admin._nav', ['admin' => $admin])
    </aside>

    <div>
        {{-- Below 900px the rail is replaced by this bar; <details> opens it without script. --}}
        <details class="sa-topbar">
            <summary>
                <img src="{{ asset('images/figma/auth-logo-mark.png') }}" alt=""><strong>inventra</strong><span class="sa-badge">Platform</span>
                <span class="sa-burger"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span class="sa-sr-only">Navigation</span></span>
            </summary>
            <div class="sa-topbar-panel">@include('super-admin._nav', ['admin' => $admin])</div>
        </details>

        <main class="sa-main">
            <header class="sa-page-head">
                <div>
                    @if($back)<a href="{{ $back['url'] }}" class="sa-back"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>{{ $back['label'] }}</a>@endif
                    <p class="sa-eyebrow">{{ $eyebrow }}</p>
                    <h1>{{ $title }}</h1>
                    @if($subtitle)<p>{{ $subtitle }}</p>@endif
                </div>
                @if($actions)<div class="sa-page-actions">{{ $actions }}</div>@endif
            </header>
            @if(session('status'))<div class="sa-flash" role="status">{{ session('status') }}</div>@endif
            {{ $slot }}
        </main>
    </div>
</div>
</body>
</html>
