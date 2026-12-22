@php
    $company = config('company');
    $open = old('registration', $values['registration_open'] ? 'open' : 'closed') === 'open';
@endphp
<x-super-admin.layout title="Settings" subtitle="Platform settings that are safe to change from here. Everything else stays in version-controlled configuration.">
    <form method="POST" action="{{ route('super-admin.settings.update') }}" class="sa-settings" novalidate>
        @csrf
        @method('PUT')

        <section class="sa-card" aria-labelledby="registration-heading">
            <div class="sa-card-head"><h2 id="registration-heading">Public registration</h2><span @class(['sa-pill', 'sa-pill-active' => $values['registration_open'], 'sa-pill-suspended' => ! $values['registration_open']])>{{ $values['registration_open'] ? 'Open' : 'Closed' }}</span></div>
            <div class="sa-card-body">
                <p class="sa-muted">Whether new businesses can sign up at /register. Closing it refuses new signups only: existing businesses keep working and their accounts sign in as normal.</p>
                <fieldset class="sa-choice" @error('registration') aria-invalid="true" @enderror>
                    <legend class="sa-sr-only">Public registration</legend>
                    <label><input type="radio" name="registration" value="open" @checked($open)> <span><strong>Open</strong><small>Anyone can create a business account.</small></span></label>
                    <label><input type="radio" name="registration" value="closed" @checked(! $open)> <span><strong>Closed</strong><small>The signup page explains that registration is closed.</small></span></label>
                </fieldset>
                @error('registration')<p class="sa-error">{{ $message }}</p>@enderror
                <div class="sa-confirm-box">
                    <p class="sa-hint">Changing this needs a reason and your confirmation.</p>
                    <div class="sa-field">
                        <label for="settings-reason">Reason</label>
                        <textarea id="settings-reason" name="reason" rows="2" maxlength="255" @error('reason') aria-invalid="true" aria-describedby="settings-reason-error" @enderror>{{ old('reason') }}</textarea>
                        @error('reason')<p id="settings-reason-error" class="sa-error">{{ $message }}</p>@enderror
                    </div>
                    <label class="sa-check"><input type="checkbox" name="confirm" value="1" @checked(old('confirm') === '1')> I confirm the change to public registration.</label>
                    @error('confirm')<p class="sa-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="sa-card sa-section" aria-labelledby="support-heading">
            <div class="sa-card-head"><h2 id="support-heading">Support contact</h2></div>
            <div class="sa-card-body">
                <p class="sa-muted">Shown on the registration-closed page and to accounts of a suspended business when they are signed out. Leave both empty to show no contact.</p>
                <div class="sa-form-grid">
                    <div class="sa-field">
                        <label for="support-email">Support email</label>
                        <input id="support-email" type="email" name="support_email" value="{{ old('support_email', $values['support_email']) }}" maxlength="255" autocomplete="off" @error('support_email') aria-invalid="true" aria-describedby="support-email-error" @enderror>
                        @error('support_email')<p id="support-email-error" class="sa-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="sa-field">
                        <label for="support-phone">Support phone (mobile)</label>
                        <input id="support-phone" type="tel" name="support_phone" value="{{ old('support_phone', $values['support_phone']) }}" maxlength="24" inputmode="tel" placeholder="+234 813 000 0000" autocomplete="off" @error('support_phone') aria-invalid="true" aria-describedby="support-phone-error" @enderror>
                        @error('support_phone')<p id="support-phone-error" class="sa-error">{{ $message }}</p>@enderror
                        <p class="sa-hint">Nigerian numbers can be local (0813…). Other countries start with + and the country code.</p>
                    </div>
                </div>
            </div>
        </section>

        <div class="sa-form-actions">
            <button type="submit" class="sa-button">Save settings</button>
            @if($lastChange)<span class="sa-muted">Last changed {{ $lastChange->updated_at?->timezone(config('business.timezone'))->format('j M Y, H:i') }} by {{ $lastChange->updatedBy?->name ?? 'a platform administrator' }}</span>@endif
        </div>
    </form>

    <section class="sa-card sa-section" aria-labelledby="identity-heading">
        <div class="sa-card-head"><h2 id="identity-heading">Platform identity</h2><span class="sa-muted">Read-only</span></div>
        <div class="sa-card-body">
            <dl class="sa-facts">
                <div><dt>Platform name</dt><dd>{{ $company['product_name'] }}</dd></div>
                <div><dt>Operated by</dt><dd>{{ $company['legal_name'] }}</dd></div>
                <div><dt>Registered office</dt><dd>{{ implode(', ', $company['registered_office']) }}</dd></div>
                <div><dt>Website</dt><dd>{{ $company['website'] }}</dd></div>
                <div><dt>Legal contact email</dt><dd>{{ $company['email'] }}</dd></div>
                <div><dt>Legal contact phone</dt><dd>{{ $company['phone_display'] }}</dd></div>
                <div><dt>Currency</dt><dd>NGN (fixed)</dd></div>
                <div><dt>Business timezone</dt><dd>{{ config('business.timezone') }} (fixed)</dd></div>
            </dl>
            <p class="sa-hint">These appear on the public website, the Privacy Policy and the Terms of Service, so they change only through a reviewed code change.</p>
        </div>
    </section>

    <section class="sa-card sa-section" aria-labelledby="not-offered-heading">
        <div class="sa-card-head"><h2 id="not-offered-heading">Not changeable here</h2></div>
        <div class="sa-card-body">
            <ul class="sa-reasons">
                <li><strong>Currency and timezone.</strong> Fixed for the installation: no record stores its own currency, and business dates were evaluated in this timezone, so changing either would reinterpret every past record.</li>
                <li><strong>Maintenance mode.</strong> It would also take this portal offline, and the deployment scripts already manage it for each release.</li>
                <li><strong>Notification preferences.</strong> The platform has no notification channel to platform administrators yet, so there is nothing to configure.</li>
                <li><strong>Mail, database, keys and other server configuration.</strong> They hold credentials and are set only in the server's environment file, never through a web page.</li>
            </ul>
        </div>
    </section>
</x-super-admin.layout>
