@php
    $links = [
        ['label' => 'Overview', 'route' => 'super-admin.dashboard', 'active' => 'super-admin.dashboard', 'icon' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>'],
        ['label' => 'Businesses', 'route' => 'super-admin.businesses.index', 'active' => 'super-admin.businesses.*', 'icon' => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6"/>'],
        ['label' => 'Users', 'route' => 'super-admin.users.index', 'active' => 'super-admin.users.*', 'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>'],
        ['label' => 'Subscriptions', 'route' => 'super-admin.subscriptions.index', 'active' => 'super-admin.subscriptions.*', 'icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/>'],
        ['label' => 'Analytics', 'route' => 'super-admin.analytics', 'active' => 'super-admin.analytics', 'icon' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>'],
        ['label' => 'Security & Audit', 'route' => 'super-admin.security', 'active' => 'super-admin.security', 'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>'],
        ['label' => 'Settings', 'route' => 'super-admin.settings', 'active' => 'super-admin.settings', 'icon' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>'],
    ];
@endphp
<nav class="sa-nav" aria-label="Platform">
    @foreach($links as $link)
        <a href="{{ route($link['route']) }}" @if(request()->routeIs($link['active'])) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $link['icon'] !!}</svg>{{ $link['label'] }}
        </a>
    @endforeach
</nav>
<div class="sa-rail-footer">
    <p title="{{ $admin->name }}">{{ $admin->name }}</p>
    <small title="{{ $admin->email }}">{{ $admin->email }}</small>
    <form method="POST" action="{{ route('super-admin.logout') }}">@csrf<button type="submit" class="sa-signout">Sign out</button></form>
</div>
