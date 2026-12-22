<x-super-admin.auth-layout title="Set up two-factor authentication" :wide="true">
    <h1>Set up two-factor authentication</h1>
    <p>The platform portal needs a second factor. Add <strong>{{ $email }}</strong> to an authenticator app, then enter the 6-digit code it shows.</p>

    <ol class="sa-steps">
        <li>Open an authenticator app such as Google Authenticator, Microsoft Authenticator or 1Password.</li>
        <li>Scan this QR code, or enter the setup key by hand.</li>
        <li>Type the current 6-digit code below.</li>
    </ol>

    <div class="sa-qr">
        <div class="sa-qr-frame">{!! $qrCode !!}</div>
        <p class="sa-setup-key" aria-label="Setup key">{{ $setupKey }}</p>
    </div>

    <form method="POST" action="{{ route('super-admin.two-factor.confirm') }}" class="sa-form" novalidate>
        @csrf
        <div class="sa-field">
            <label for="code">6-digit code</label>
            <input id="code" name="code" class="is-code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required autofocus @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')<p id="code-error" class="sa-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="sa-button">Confirm and continue</button>
    </form>
    <p class="sa-auth-note">Keep the setup key private. Anyone who has it can generate your codes.</p>
</x-super-admin.auth-layout>
