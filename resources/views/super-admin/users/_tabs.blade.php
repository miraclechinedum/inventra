<nav class="sa-tabs" aria-label="User directories">
    <a href="{{ route('super-admin.users.index') }}" @if(request()->routeIs('super-admin.users.index', 'super-admin.users.show')) aria-current="page" @endif>Business users <span class="sa-tab-count">{{ number_format($counts['business']) }}</span></a>
    <a href="{{ route('super-admin.users.platform') }}" @if(request()->routeIs('super-admin.users.platform', 'super-admin.users.platform.show')) aria-current="page" @endif>Platform administrators <span class="sa-tab-count">{{ number_format($counts['platform']) }}</span></a>
</nav>
