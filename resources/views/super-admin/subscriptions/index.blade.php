@php
    $tz = config('business.timezone');
    $day = fn ($value) => $value ? $value->timezone($tz)->format('j M Y') : '—';
    $price = function ($plan): string {
        if ($plan->price_minor === null) {
            return 'Not priced';
        }
        $major = intdiv($plan->price_minor, 100);
        $minor = str_pad((string) ($plan->price_minor % 100), 2, '0', STR_PAD_LEFT);

        return $plan->currency.' '.number_format($major).'.'.$minor.' / '.$plan->billing_interval;
    };
@endphp
<x-super-admin.layout title="Subscriptions" subtitle="Each business's plan and subscription state, as recorded. Read-only.">
    <div class="sa-notice" role="note">
        <strong>No billing is connected.</strong>
        Subscriptions move between trial, active, grace and suspended on their recorded dates. There is no payment integration, so no payments, invoices or revenue are shown, and plans or statuses cannot be changed from here.
    </div>

    <ul class="sa-stats" aria-label="Subscriptions by status">
        @foreach($statuses as $status)
            <li class="sa-card"><span>{{ $status->label() }}</span><strong>{{ number_format($statusCounts[$status->value] ?? 0) }}</strong></li>
        @endforeach
    </ul>

    <section class="sa-card">
        <div class="sa-card-head"><h2>Business subscriptions</h2><span class="sa-muted">{{ number_format($statusCounts->sum()) }} in total</span></div>
        <x-super-admin.filters :action="route('super-admin.subscriptions.index')" label="Filter subscriptions">
            <div class="sa-field sa-field-grow"><label for="subscription-search">Search</label><input id="subscription-search" type="search" name="search" value="{{ request()->query('search') }}" maxlength="120" placeholder="Business name, ID or plan"></div>
            <div class="sa-field"><label for="subscription-status">Status</label>
                <select id="subscription-status" name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request()->query('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select>
            </div>
            <div class="sa-field"><label for="subscription-plan">Plan</label>
                <select id="subscription-plan" name="plan"><option value="">All plans</option>@foreach($plans as $plan)<option value="{{ $plan->id }}" @selected((string) request()->query('plan') === (string) $plan->id)>{{ $plan->name }}</option>@endforeach</select>
            </div>
        </x-super-admin.filters>

        @if($subscriptions->isEmpty())
            <p class="sa-empty">{{ request()->hasAny(['search', 'status', 'plan']) ? 'No subscriptions match these filters.' : 'No business has a subscription yet.' }}</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table sa-table-stack">
                    <thead>
                        <tr>
                            <th scope="col" class="sa-num sa-col-sn">S/N</th>
                            <x-super-admin.sort key="business" label="Business" default="started"/>
                            <x-super-admin.sort key="plan" label="Plan" default="started"/>
                            <x-super-admin.sort key="status" label="Status" default="started"/>
                            <x-super-admin.sort key="started" label="Started" default="started"/>
                            <x-super-admin.sort key="trial_ends" label="Trial ends" default="started"/>
                            <x-super-admin.sort key="period_ends" label="Period ends" default="started"/>
                            <th scope="col">Grace ends</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($subscriptions as $subscription)
                        <tr>
                            <td data-label="S/N" class="sa-num sa-muted">{{ $subscriptions->firstItem() + $loop->index }}</td>
                            <td data-label="Business"><span><a class="sa-row-link" href="{{ route('super-admin.businesses.show', $subscription->business_id) }}">{{ $subscription->business_name }}</a>@if($subscription->business_status === 'suspended')<br><span class="sa-muted">Business suspended</span>@endif</span></td>
                            <td data-label="Plan">{{ $subscription->plan_name }}</td>
                            <td data-label="Status"><x-super-admin.status :value="$subscription->status"/></td>
                            <td data-label="Started" class="sa-nowrap">{{ $day($subscription->created_at) }}</td>
                            <td data-label="Trial ends" class="sa-nowrap">{{ $day($subscription->trial_ends_at) }}</td>
                            <td data-label="Period ends" class="sa-nowrap">{{ $day($subscription->current_period_ends_at) }}</td>
                            <td data-label="Grace ends" class="sa-nowrap">{{ $day($subscription->grace_ends_at) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-super-admin.pagination :paginator="$subscriptions" noun="subscription" label="Subscription pages"/>
    </section>

    <section class="sa-card sa-section" aria-labelledby="plans">
        <div class="sa-card-head"><h2 id="plans">Plan catalogue</h2><span class="sa-muted">Defined in code and synchronised with <code>inventra:sync-plans</code></span></div>
        @if($plans->isEmpty())
            <p class="sa-empty">No plans are defined.</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table">
                    <thead><tr><th scope="col">Plan</th><th scope="col">Key</th><th scope="col">Offered</th><th scope="col">Price</th><th scope="col" class="sa-num">Trial days</th><th scope="col" class="sa-num">Subscriptions</th></tr></thead>
                    <tbody>
                    @foreach($plans as $plan)
                        <tr>
                            <td>{{ $plan->name }}</td>
                            <td class="sa-code">{{ $plan->key }}</td>
                            <td>{{ $plan->is_active ? 'Yes' : 'No' }}</td>
                            <td class="sa-nowrap">{{ $price($plan) }}</td>
                            <td class="sa-num">{{ number_format($plan->trial_days) }}</td>
                            <td class="sa-num">{{ number_format((int) $plan->subscriptions_count) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-super-admin.layout>
