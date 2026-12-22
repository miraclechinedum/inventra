@props(['title', 'wide' => false])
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
<main class="sa-auth">
    <section @class(['sa-auth-card', 'is-wide' => $wide])>
        <div class="sa-auth-brand"><img src="{{ asset('images/figma/auth-logo-mark.png') }}" alt=""><strong>inventra</strong><span class="sa-badge">Platform</span></div>
        {{ $slot }}
    </section>
</main>
</body>
</html>
