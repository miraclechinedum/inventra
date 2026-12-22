@php
    $roleLabel = fn ($role) => \App\Enums\UserRole::tryFrom((string) $role)?->label() ?? ucfirst((string) $role);
    $subscriptionLabel = fn ($status) => \App\Enums\SubscriptionStatus::tryFrom((string) $status)?->label() ?? ucfirst((string) $status);
@endphp
<x-super-admin.layout title="Analytics" subtitle="Platform-wide trends from stored records. Counts only: there is no billing data, so no revenue figures.">
    <section class="sa-card">
        <form method="GET" action="{{ route('super-admin.analytics') }}" class="sa-filters" aria-label="Reporting period">
            <div class="sa-field"><label for="analytics-from">From</label><input id="analytics-from" type="date" name="from" value="{{ $from->toDateString() }}" required></div>
            <div class="sa-field"><label for="analytics-to">To</label><input id="analytics-to" type="date" name="to" value="{{ $to->toDateString() }}" required></div>
            <div class="sa-filters-actions">
                <button type="submit" class="sa-button sa-button-sm">Apply</button>
                <a href="{{ route('super-admin.analytics') }}" class="sa-button sa-button-sm sa-button-ghost">Last 30 days</a>
            </div>
        </form>
        @if($errors->any())<p class="sa-error sa-filters-error" role="alert">{{ $errors->first() }}</p>@endif
        <p class="sa-hint sa-card-foot">{{ $from->format('j M Y') }} to {{ $to->format('j M Y') }} ({{ config('business.timezone') }}), shown {{ $report['monthly'] ? 'by month' : 'by day' }}. Totals marked "now" are current, whatever the period.</p>
    </section>

    <ul class="sa-stats sa-section" aria-label="Summary">
        <li class="sa-card"><span>Businesses now</span><strong>{{ number_format($report['totals']['businesses']) }}</strong><small>{{ number_format($report['totals']['active']) }} active · {{ number_format($report['totals']['suspended']) }} suspended</small></li>
        <li class="sa-card"><span>Business users now</span><strong>{{ number_format($report['totals']['users']) }}</strong><small>All roles and statuses</small></li>
        <li class="sa-card"><span>New businesses</span><strong>{{ number_format($report['period']['businesses']) }}</strong><small>Registered in this period</small></li>
        <li class="sa-card"><span>New users</span><strong>{{ number_format($report['period']['users']) }}</strong><small>Created in this period</small></li>
        <li class="sa-card"><span>Completed sales</span><strong>{{ number_format($report['period']['sales']) }}</strong><small>Recorded by all businesses</small></li>
        <li class="sa-card"><span>Trading businesses</span><strong>{{ number_format($report['period']['tradingBusinesses']) }}</strong><small>With at least one completed sale</small></li>
    </ul>

    <div class="sa-charts sa-section">
        <section class="sa-card"><x-super-admin.bar-chart :series="$report['series']['businesses']" title="Business registrations" noun="registration"/></section>
        <section class="sa-card"><x-super-admin.bar-chart :series="$report['series']['users']" title="New user accounts" noun="account"/></section>
        <section class="sa-card sa-chart-wide"><x-super-admin.bar-chart :series="$report['series']['sales']" title="Completed sales, all businesses" noun="sale"/></section>
    </div>

    <div class="sa-grid-3 sa-section">
        <section class="sa-card" aria-labelledby="by-role">
            <div class="sa-card-head"><h2 id="by-role">Users by role</h2><span class="sa-muted">Now</span></div>
            @include('super-admin._breakdown', ['counts' => $report['usersByRole'], 'label' => $roleLabel, 'empty' => 'No business users yet.'])
        </section>
        <section class="sa-card" aria-labelledby="by-status">
            <div class="sa-card-head"><h2 id="by-status">Users by status</h2><span class="sa-muted">Now</span></div>
            @include('super-admin._breakdown', ['counts' => $report['usersByStatus'], 'label' => fn ($s) => ucfirst((string) $s), 'empty' => 'No business users yet.'])
        </section>
        <section class="sa-card" aria-labelledby="by-subscription">
            <div class="sa-card-head"><h2 id="by-subscription">Subscriptions by status</h2><span class="sa-muted">Now</span></div>
            @include('super-admin._breakdown', ['counts' => $report['subscriptionsByStatus'], 'label' => $subscriptionLabel, 'empty' => 'No subscriptions yet.'])
        </section>
    </div>
</x-super-admin.layout>
