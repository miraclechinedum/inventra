{{--
    Public website pages other than the homepage (About, Privacy Policy, Terms of Service).
    Like home.blade.php it is standalone: no application navigation, user context or business
    data is rendered, so these pages are safe to serve to anyone.
--}}
@props(['title', 'description'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ config('company.product_name') }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="theme-color" content="#1d4ed8">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('company.product_name') }}">
    <meta property="og:title" content="{{ $title }} · {{ config('company.product_name') }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @fonts(['space-grotesk'])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="inventra-home inventra-site">
<a href="#content" class="home-skip">Skip to content</a>

<header class="home-nav" data-home-nav>
    <div class="home-shell home-nav-inner">
        <a href="{{ route('home') }}" class="home-brand" aria-label="Inventra home">
            <img src="{{ asset('images/figma/inventra-logo.png') }}" alt="Inventra" width="116" height="32">
        </a>
        <div class="home-nav-actions">
            <a href="{{ route('login') }}" class="home-nav-signin">Sign in</a>
            <a href="{{ route('register') }}" class="home-btn home-btn-primary home-btn-sm">Get started</a>
        </div>
    </div>
</header>

<main id="content">
    {{ $slot }}
</main>

<x-site-footer />
@livewireScriptConfig
</body>
</html>
