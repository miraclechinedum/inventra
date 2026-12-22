<x-super-admin.layout title="Security & Audit" subtitle="Your sign-in protection and every recorded platform event.">
    <section class="sa-card" aria-labelledby="your-security">
        <div class="sa-card-head"><h2 id="your-security">Your account</h2></div>
        <div class="sa-card-body">
            <dl class="sa-facts">
                <div><dt>Name</dt><dd>{{ $admin->name }}</dd></div>
                <div><dt>Email</dt><dd>{{ $admin->email }}</dd></div>
                <div><dt>Two-factor authentication</dt><dd><span class="sa-pill sa-pill-active">On</span> since {{ $admin->mfa_confirmed_at?->timezone(config('business.timezone'))->format('j M Y') }}</dd></div>
                <div><dt>Recovery codes remaining</dt><dd>{{ $admin->remainingRecoveryCodes() }} of {{ config('super_admin.mfa.recovery_codes') }}</dd></div>
                <div><dt>Last sign-in</dt><dd>{{ $admin->last_login_at?->timezone(config('business.timezone'))->format('j M Y, H:i') ?? '—' }}</dd></div>
                <div><dt>Last sign-in IP address</dt><dd class="sa-code">{{ $admin->last_login_ip ?? '—' }}</dd></div>
                <div><dt>Idle sign-out</dt><dd>After {{ config('super_admin.idle_timeout_minutes') }} minutes without activity</dd></div>
            </dl>
        </div>
    </section>

    <section class="sa-card sa-section" aria-labelledby="recovery-codes">
        <div class="sa-card-head"><h2 id="recovery-codes">Recovery codes</h2></div>
        <div class="sa-card-body">
            <p class="sa-muted">Generate a new set if you have used most of yours or think they may have been seen. Every earlier code stops working immediately.</p>
            <form method="POST" action="{{ route('super-admin.security.recovery-codes') }}" class="sa-form sa-form-inline" novalidate>
                @csrf
                <div class="sa-field">
                    <label for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required @error('code') aria-invalid="true" @enderror>
                </div>
                <div class="sa-field">
                    <label for="regenerate-code">Authenticator code</label>
                    <input id="regenerate-code" name="code" class="is-code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required @error('code') aria-invalid="true" aria-describedby="regenerate-error" @enderror>
                </div>
                <button type="submit" class="sa-button">Generate new codes</button>
            </form>
            @error('code')<p id="regenerate-error" class="sa-error" role="alert">{{ $message }}</p>@enderror
        </div>
    </section>

    <section class="sa-card sa-section" aria-labelledby="audit-trail">
        <div class="sa-card-head"><h2 id="audit-trail">Platform audit trail</h2><span class="sa-muted">{{ number_format($entries->total()) }} {{ Str::plural('event', $entries->total()) }}</span></div>
        @include('super-admin._audit-table', ['entries' => $entries, 'compact' => false])
        <x-super-admin.pagination :paginator="$entries" noun="event" label="Audit trail pages"/>
    </section>
</x-super-admin.layout>
