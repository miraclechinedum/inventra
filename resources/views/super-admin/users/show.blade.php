@php
    $tz = config('business.timezone');
    $at = fn ($value, $format = 'j M Y, H:i') => $value ? $value->timezone($tz)->format($format) : '—';
@endphp
<x-super-admin.layout :title="$account->name" eyebrow="Business user" :subtitle="$account->email" :back="['url' => route('super-admin.users.index'), 'label' => 'Users']">
    <x-slot:actions><x-super-admin.status :value="$account->status"/></x-slot:actions>
    <section class="sa-card">
        <div class="sa-card-head"><h2>Account</h2><span class="sa-muted">Read-only. The business's Administrator manages this account.</span></div>
        <div class="sa-card-body">
            <dl class="sa-facts">
                <div><dt>Name</dt><dd>{{ $account->name }}</dd></div>
                <div><dt>Email</dt><dd class="sa-break">{{ $account->email }}</dd></div>
                <div><dt>Phone</dt><dd>{{ $account->phone ?: '—' }}</dd></div>
                <div><dt>Business</dt><dd>@if($account->business)<a class="sa-link" href="{{ route('super-admin.businesses.show', $account->business) }}">{{ $account->business->name }}</a> <x-super-admin.status :value="$account->business->status"/>@else — @endif</dd></div>
                <div><dt>Role</dt><dd>{{ $account->role->label() }}</dd></div>
                <div><dt>Status</dt><dd><x-super-admin.status :value="$account->status"/>@if($account->locked_until && $account->locked_until->isFuture()) <span class="sa-muted">until {{ $at($account->locked_until) }}</span>@endif</dd></div>
                <div><dt>Email verified</dt><dd>@if($account->email_verified_at) {{ $at($account->email_verified_at, 'j M Y') }} @elseif($account->email_verification_required) Not yet @else Not required @endif</dd></div>
                <div><dt>Must change password</dt><dd>{{ $account->force_password_change ? 'Yes, at next sign-in' : 'No' }}</dd></div>
                <div><dt>Quick PIN</dt><dd>{{ $account->quick_pin_setup_completed ? 'Set up' : 'Not set up' }}</dd></div>
                <div><dt>Failed sign-ins in a row</dt><dd>{{ number_format($account->failed_login_attempts ?? 0) }}</dd></div>
                <div><dt>Last sign-in</dt><dd>{{ $at($account->last_login_at) }}</dd></div>
                <div><dt>Last sign-in IP address</dt><dd class="sa-code">{{ $account->last_login_ip ?? '—' }}</dd></div>
                <div><dt>Registered</dt><dd>{{ $at($account->created_at) }}</dd></div>
                <div><dt>Last updated</dt><dd>{{ $at($account->updated_at) }}</dd></div>
            </dl>
        </div>
    </section>
</x-super-admin.layout>
