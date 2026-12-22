@php
    $tz = config('business.timezone');
    $date = fn ($value, $format = 'j M Y') => $value ? \Carbon\CarbonImmutable::parse($value)->timezone($tz)->format($format) : '—';
    $roleLabel = fn ($role) => \App\Enums\UserRole::tryFrom((string) $role)?->label() ?? ucfirst((string) $role);
@endphp
<x-super-admin.layout :title="$business->name" eyebrow="Business #{{ $business->id }}" subtitle="Registered {{ $date($business->created_at) }}" :back="['url' => route('super-admin.businesses.index'), 'label' => 'Businesses']">
    <x-slot:actions><x-super-admin.status :value="$business->status"/></x-slot:actions>

    @if($business->isActive() === false && $lastSuspension)
        <div class="sa-notice sa-notice-danger" role="status">
            <strong>Suspended {{ $date($lastSuspension->created_at, 'j M Y, H:i') }}</strong>
            by {{ $lastSuspension->actor_name ?? 'a platform administrator' }}.
            @if(($lastSuspension->metadata['reason'] ?? null))Reason: {{ $lastSuspension->metadata['reason'] }}@endif
        </div>
    @endif

    <div class="sa-grid-2">
        <section class="sa-card" aria-labelledby="profile">
            <div class="sa-card-head"><h2 id="profile">Business profile</h2></div>
            <div class="sa-card-body">
                <dl class="sa-facts">
                    <div><dt>Account name</dt><dd>{{ $business->name }}</dd></div>
                    <div><dt>Trading name</dt><dd>{{ $profile?->business_name ?: '—' }}</dd></div>
                    <div><dt>Legal name</dt><dd>{{ $profile?->legal_name ?: '—' }}</dd></div>
                    <div><dt>Business type</dt><dd>{{ $profile?->business_type ?: '—' }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $profile?->business_email ?: '—' }}</dd></div>
                    <div><dt>Phone</dt><dd>{{ $profile?->business_phone ?: '—' }}</dd></div>
                    <div><dt>Address</dt><dd>{{ collect([$profile?->business_address, $profile?->city, $profile?->state])->filter()->implode(', ') ?: '—' }}</dd></div>
                    <div><dt>Tax number</dt><dd>{{ $profile?->tax_number ?: '—' }}</dd></div>
                </dl>
                @unless($profile)<p class="sa-warning">This business has no settings record. It is an incomplete tenant.</p>@endunless
                <p class="sa-hint">The trading profile is managed by the business's own Administrator in Business Settings. The platform can change only the account name.</p>
                <details class="sa-disclosure" @if($errors->has('name')) open @endif>
                    <summary>Edit account name</summary>
                    <form method="POST" action="{{ route('super-admin.businesses.update', $business) }}" class="sa-form sa-form-row" novalidate>
                        @csrf
                        @method('PATCH')
                        <div class="sa-field sa-field-grow">
                            <label for="business-name">Account name</label>
                            <input id="business-name" name="name" value="{{ old('name', $business->name) }}" maxlength="150" required @error('name') aria-invalid="true" aria-describedby="business-name-error" @enderror>
                            @error('name')<p id="business-name-error" class="sa-error">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="sa-button">Save name</button>
                    </form>
                </details>
            </div>
        </section>

        <section class="sa-card" aria-labelledby="registration">
            <div class="sa-card-head"><h2 id="registration">Registration and subscription</h2></div>
            <div class="sa-card-body">
                <dl class="sa-facts">
                    <div><dt>Registered</dt><dd>{{ $date($business->created_at, 'j M Y, H:i') }}</dd></div>
                    <div><dt>First administrator</dt><dd>@if($owner)<a class="sa-link" href="{{ route('super-admin.users.show', $owner->id) }}">{{ $owner->name }}</a><br><span class="sa-muted">{{ $owner->email }}</span>@else — @endif</dd></div>
                    <div><dt>Owner email verified</dt><dd>@if(! $owner) — @elseif($owner->email_verified_at) Yes, {{ $date($owner->email_verified_at) }} @elseif($owner->email_verification_required) Not yet @else Not required @endif</dd></div>
                    <div><dt>Users</dt><dd>{{ number_format($userCount) }}@if($roleCounts->isNotEmpty()) <span class="sa-muted">({{ $roleCounts->map(fn ($n, $role) => $n.' '.Str::plural(Str::lower($roleLabel($role)), (int) $n))->implode(', ') }})</span>@endif</dd></div>
                    <div><dt>Plan</dt><dd>{{ $subscription?->plan?->name ?? 'No subscription' }}</dd></div>
                    <div><dt>Subscription</dt><dd>@if($subscription)<x-super-admin.status :value="$subscription->status"/>@else — @endif</dd></div>
                    @if($subscription?->trial_ends_at)<div><dt>Trial ends</dt><dd>{{ $date($subscription->trial_ends_at) }}</dd></div>@endif
                    @if($subscription?->current_period_ends_at)<div><dt>Current period ends</dt><dd>{{ $date($subscription->current_period_ends_at) }}</dd></div>@endif
                    <div><dt>Completed sales</dt><dd>{{ number_format($completedSales) }}</dd></div>
                    <div><dt>Last sale date</dt><dd>{{ $lastSaleDate ? \Carbon\CarbonImmutable::parse($lastSaleDate)->format('j M Y') : '—' }}</dd></div>
                </dl>
            </div>
        </section>
    </div>

    <section class="sa-card sa-section" aria-labelledby="access">
        <div class="sa-card-head"><h2 id="access">Access</h2></div>
        <div class="sa-card-body">
            @if($business->isActive())
                <p class="sa-muted">Suspending signs out every account in this business at once and refuses their sign-ins until it is reactivated. Nothing is deleted.</p>
                <details class="sa-disclosure sa-disclosure-danger" @if($errors->hasAny(['reason', 'confirm', 'status'])) open @endif>
                    <summary>Suspend this business…</summary>
                    <form method="POST" action="{{ route('super-admin.businesses.suspend', $business) }}" class="sa-form" novalidate>
                        @csrf
                        <div class="sa-field">
                            <label for="suspend-reason">Reason for suspension</label>
                            <textarea id="suspend-reason" name="reason" rows="3" maxlength="255" required @error('reason') aria-invalid="true" aria-describedby="suspend-reason-error" @enderror>{{ old('reason') }}</textarea>
                            @error('reason')<p id="suspend-reason-error" class="sa-error">{{ $message }}</p>@enderror
                            <p class="sa-hint">Recorded in the platform audit trail. Do not include passwords or codes.</p>
                        </div>
                        <label class="sa-check"><input type="checkbox" name="confirm" value="1" required @error('confirm') aria-invalid="true" @enderror> I understand that all {{ number_format($userCount) }} {{ Str::plural('account', $userCount) }} of {{ $business->name }} will be signed out and refused until the business is reactivated.</label>
                        @error('confirm')<p class="sa-error">{{ $message }}</p>@enderror
                        @error('status')<p class="sa-error">{{ $message }}</p>@enderror
                        <div><button type="submit" class="sa-button sa-button-danger">Suspend business</button></div>
                    </form>
                </details>
            @else
                <p class="sa-muted">Reactivating lets this business's accounts sign in again. Commercial access still follows its subscription.</p>
                <details class="sa-disclosure" @if($errors->hasAny(['reason', 'confirm', 'status'])) open @endif>
                    <summary>Reactivate this business…</summary>
                    <form method="POST" action="{{ route('super-admin.businesses.activate', $business) }}" class="sa-form" novalidate>
                        @csrf
                        <div class="sa-field">
                            <label for="activate-reason">Note (optional)</label>
                            <textarea id="activate-reason" name="reason" rows="2" maxlength="255">{{ old('reason') }}</textarea>
                            @error('reason')<p class="sa-error">{{ $message }}</p>@enderror
                        </div>
                        <label class="sa-check"><input type="checkbox" name="confirm" value="1" required> I confirm that {{ $business->name }} may sign in again.</label>
                        @error('confirm')<p class="sa-error">{{ $message }}</p>@enderror
                        @error('status')<p class="sa-error">{{ $message }}</p>@enderror
                        <div><button type="submit" class="sa-button">Reactivate business</button></div>
                    </form>
                </details>
            @endif
        </div>
    </section>

    <section class="sa-card sa-section" aria-labelledby="users">
        <div class="sa-card-head"><h2 id="users">Users</h2>@if($userCount > $users->count())<a href="{{ route('super-admin.users.index', ['business' => $business->id]) }}">All {{ number_format($userCount) }} users</a>@endif</div>
        @if($users->isEmpty())
            <p class="sa-empty">This business has no user accounts.</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table sa-table-stack">
                    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Last sign-in</th></tr></thead>
                    <tbody>
                    @foreach($users as $user)
                        <tr>
                            <td data-label="Name"><a class="sa-row-link" href="{{ route('super-admin.users.show', $user->id) }}">{{ $user->name }}</a></td>
                            <td data-label="Email">{{ $user->email }}</td>
                            <td data-label="Role">{{ $user->role->label() }}</td>
                            <td data-label="Status"><x-super-admin.status :value="$user->status"/></td>
                            <td class="sa-nowrap" data-label="Last sign-in">{{ $date($user->last_login_at, 'j M Y, H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="sa-grid-2 sa-section">
        <section class="sa-card" aria-labelledby="platform-history">
            <div class="sa-card-head"><h2 id="platform-history">Platform actions</h2></div>
            @if($platformHistory->isEmpty())
                <p class="sa-empty">No platform administrator has acted on this business.</p>
            @else
                <ul class="sa-timeline">
                    @foreach($platformHistory as $entry)
                        <li><strong>{{ $entry->label() }}</strong> <span class="sa-muted">by {{ $entry->actor_name ?? 'Unknown' }} · {{ $date($entry->created_at, 'j M Y, H:i') }}</span>@if($entry->metadata['reason'] ?? null)<br><span class="sa-muted">{{ $entry->metadata['reason'] }}</span>@endif</li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="sa-card" aria-labelledby="business-activity">
            <div class="sa-card-head"><h2 id="business-activity">Recent business activity</h2></div>
            @if($recentEvents->isEmpty())
                <p class="sa-empty">No activity recorded in this business yet.</p>
            @else
                <ul class="sa-timeline">
                    @foreach($recentEvents as $event)
                        <li><strong>{{ Str::ucfirst(str_replace('_', ' ', $event->action)) }}</strong> <span class="sa-muted">by {{ $event->actor_name_snapshot ?? 'System' }} · {{ $date($event->created_at, 'j M Y, H:i') }}</span></li>
                    @endforeach
                </ul>
                <p class="sa-hint sa-card-foot">Event names only. The business's own records stay in its audit trail.</p>
            @endif
        </section>
    </div>
</x-super-admin.layout>
