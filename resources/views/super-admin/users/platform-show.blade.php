@php
    $tz = config('business.timezone');
    $at = fn ($value, $format = 'j M Y, H:i') => $value ? $value->timezone($tz)->format($format) : '—';
@endphp
<x-super-admin.layout :title="$record->name" eyebrow="Platform administrator" :subtitle="$record->email" :back="['url' => route('super-admin.users.platform'), 'label' => 'Platform administrators']">
    <x-slot:actions><x-super-admin.status :value="$record->is_active ? 'active' : 'inactive'"/></x-slot:actions>
    <section class="sa-card">
        <div class="sa-card-head"><h2>Account</h2><span class="sa-muted">Read-only. Accounts are created and recovered only from the server command line.</span></div>
        <div class="sa-card-body">
            <dl class="sa-facts">
                <div><dt>Name</dt><dd>{{ $record->name }}</dd></div>
                <div><dt>Email</dt><dd class="sa-break">{{ $record->email }}</dd></div>
                <div><dt>Status</dt><dd><x-super-admin.status :value="$record->is_active ? 'active' : 'inactive'"/>@if($record->locked_until && $record->locked_until->isFuture()) <span class="sa-muted">locked until {{ $at($record->locked_until) }}</span>@endif</dd></div>
                <div><dt>Two-factor authentication</dt><dd>{{ $record->mfa_confirmed_at ? 'Enrolled '.$at($record->mfa_confirmed_at, 'j M Y') : 'Not enrolled yet' }}</dd></div>
                <div><dt>Last sign-in</dt><dd>{{ $at($record->last_login_at) }}</dd></div>
                <div><dt>Last sign-in IP address</dt><dd class="sa-code">{{ $record->last_login_ip ?? '—' }}</dd></div>
                <div><dt>Created</dt><dd>{{ $at($record->created_at) }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ $at($record->updated_at) }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="sa-card sa-section" aria-labelledby="admin-activity">
        <div class="sa-card-head"><h2 id="admin-activity">Activity</h2></div>
        @if($activity->isEmpty())
            <p class="sa-empty">No activity recorded for this administrator.</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table">
                    <thead><tr><th scope="col" class="sa-num sa-col-sn">S/N</th><th scope="col">Date &amp; time</th><th scope="col">Activity</th><th scope="col">Target</th><th scope="col">IP address</th></tr></thead>
                    <tbody>
                    @foreach($activity as $entry)
                        <tr>
                            <td class="sa-num sa-muted">{{ $activity->firstItem() + $loop->index }}</td>
                            <td class="sa-nowrap">{{ $at($entry->created_at) }}</td>
                            <td><span @class(['sa-pill', 'sa-pill-warning' => $entry->isFailure(), 'sa-pill-neutral' => ! $entry->isFailure()])>{{ $entry->label() }}</span></td>
                            <td>{{ $entry->target_label ?? '—' }}</td>
                            <td class="sa-code sa-nowrap">{{ $entry->ip_address ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-super-admin.pagination :paginator="$activity" noun="activity" label="Activity pages"/>
    </section>
</x-super-admin.layout>
