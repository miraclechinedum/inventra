<x-super-admin.layout title="Overview" subtitle="Every business on Inventra, from live data.">
    @php
        $cards = [
            ['label' => 'Total businesses', 'value' => $metrics['businesses'], 'note' => number_format($metrics['newThisMonth']).' in the last 30 days', 'url' => route('super-admin.businesses.index'), 'cta' => 'View businesses'],
            ['label' => 'Active businesses', 'value' => $metrics['active'], 'note' => 'Can sign in and operate', 'url' => route('super-admin.businesses.index', ['status' => 'active']), 'cta' => 'View active'],
            ['label' => 'Suspended businesses', 'value' => $metrics['suspended'], 'note' => 'Refused at sign-in', 'url' => route('super-admin.businesses.index', ['status' => 'suspended']), 'cta' => 'View suspended'],
            ['label' => 'Total users', 'value' => $metrics['users'], 'note' => 'Business accounts, all roles', 'url' => route('super-admin.users.index'), 'cta' => 'View users'],
            ['label' => 'Platform administrators', 'value' => $metrics['platformAdmins'], 'note' => 'Active', 'url' => route('super-admin.users.platform', ['status' => 'active']), 'cta' => 'View administrators'],
        ];
    @endphp
    <ul class="sa-metrics" aria-label="Platform totals">
        @foreach($cards as $card)
            <li>
                <a href="{{ $card['url'] }}" class="sa-card sa-metric sa-metric-link">
                    <span class="sa-metric-label">{{ $card['label'] }}</span>
                    <strong class="sa-metric-value">{{ number_format($card['value']) }}</strong>
                    <small>{{ $card['note'] }}</small>
                    <span class="sa-metric-cta">{{ $card['cta'] }}<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                </a>
            </li>
        @endforeach
    </ul>

    <section class="sa-card" aria-labelledby="recent-activity">
        <div class="sa-card-head"><h2 id="recent-activity">Recent platform activity</h2><a href="{{ route('super-admin.security') }}">Full audit trail</a></div>
        <x-super-admin.filters :action="route('super-admin.dashboard')" label="Filter platform activity">
            <div class="sa-field sa-field-grow"><label for="activity-search">Search</label><input id="activity-search" type="search" name="search" value="{{ request()->query('search') }}" maxlength="120" placeholder="Administrator, activity, target or IP"></div>
            <div class="sa-field"><label for="activity-from">From</label><input id="activity-from" type="date" name="from" value="{{ request()->query('from') }}"></div>
            <div class="sa-field"><label for="activity-to">To</label><input id="activity-to" type="date" name="to" value="{{ request()->query('to') }}"></div>
            <div class="sa-field"><label for="activity-type">Activity</label>
                <select id="activity-type" name="type"><option value="">All activity</option>@foreach($typeOptions as $action => $label)<option value="{{ $action }}" @selected(request()->query('type') === $action)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="sa-field"><label for="activity-admin">Administrator</label>
                <select id="activity-admin" name="admin"><option value="">All administrators</option>@foreach($adminOptions as $option)<option value="{{ $option->id }}" @selected((string) request()->query('admin') === (string) $option->id)>{{ $option->name }}</option>@endforeach</select>
            </div>
        </x-super-admin.filters>

        @if($entries->isEmpty())
            <p class="sa-empty">{{ request()->hasAny(['search', 'from', 'to', 'type', 'admin']) ? 'No activity matches these filters.' : 'No platform activity recorded yet.' }}</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table sa-table-stack">
                    <caption class="sa-sr-only">Platform activity, newest first unless sorted otherwise</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="sa-num sa-col-sn">S/N</th>
                            <x-super-admin.sort key="date" label="Date & time" default="date"/>
                            <x-super-admin.sort key="administrator" label="Administrator" default="date"/>
                            <x-super-admin.sort key="activity" label="Activity" default="date"/>
                            <th scope="col">Target</th>
                            <th scope="col">IP address</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($entries as $entry)
                        <tr>
                            <td data-label="S/N" class="sa-num sa-muted">{{ $entries->firstItem() + $loop->index }}</td>
                            <td data-label="Date &amp; time" class="sa-nowrap"><time datetime="{{ $entry->created_at?->toIso8601String() }}">{{ $entry->created_at?->timezone(config('business.timezone'))->format('j M Y, H:i') }}</time></td>
                            <td data-label="Administrator"><span>{{ $entry->actor_name ?? 'Unknown' }}@if($entry->actor_email)<br><span class="sa-muted">{{ $entry->actor_email }}</span>@endif</span></td>
                            <td data-label="Activity"><span @class(['sa-pill', 'sa-pill-warning' => $entry->isFailure(), 'sa-pill-neutral' => ! $entry->isFailure()])>{{ $entry->label() }}</span></td>
                            <td data-label="Target">
                                @if($entry->target_type === 'Business' && $entry->target_id)
                                    <a class="sa-link" href="{{ route('super-admin.businesses.show', $entry->target_id) }}">{{ $entry->target_label ?? 'Business #'.$entry->target_id }}</a>
                                @elseif($entry->target_label)
                                    {{ $entry->target_label }}
                                @else
                                    <span class="sa-muted">—</span>
                                @endif
                            </td>
                            <td data-label="IP address" class="sa-code sa-nowrap">{{ $entry->ip_address ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-super-admin.pagination :paginator="$entries" noun="activity" label="Activity pages"/>
    </section>
</x-super-admin.layout>
