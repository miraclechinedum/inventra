<x-super-admin.auth-layout title="Two-factor authentication">
    <h1>Two-factor authentication</h1>
    <p>Enter the 6-digit code from your authenticator app.</p>

    <form method="POST" action="{{ route('super-admin.two-factor.verify') }}" class="sa-form" novalidate>
        @csrf
        <div class="sa-field">
            <label for="code">6-digit code</label>
            <input id="code" name="code" class="is-code" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required autofocus @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')<p id="code-error" class="sa-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="sa-button">Sign in</button>
    </form>

    <details class="sa-divider" @error('recovery_code') open @enderror>
        <summary>Lost your authenticator? Use a recovery code</summary>
        <form method="POST" action="{{ route('super-admin.two-factor.recover') }}" class="sa-form" novalidate>
            @csrf
            <div class="sa-field">
                <label for="recovery_code">Recovery code</label>
                <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="32" placeholder="XXXXX-XXXXX" @error('recovery_code') aria-invalid="true" aria-describedby="recovery-error" @enderror>
                @error('recovery_code')<p id="recovery-error" class="sa-error">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="sa-button">Use recovery code</button>
        </form>
    </details>
</x-super-admin.auth-layout>
