<x-super-admin.auth-layout title="Save your recovery codes" :wide="true">
    <h1>Save your recovery codes</h1>
    <p>Two-factor authentication is on. If you lose your authenticator app, each of these codes signs you in once.</p>

    <ul class="sa-codes" aria-label="Recovery codes">
        @foreach($codes as $code)<li>{{ $code }}</li>@endforeach
    </ul>

    <p class="sa-warning">This is the only time these codes are shown. Store them somewhere safe and offline, such as a password manager, before you continue.</p>

    <div class="sa-form">
        <a href="{{ route('super-admin.dashboard') }}" class="sa-button">I have saved my codes — continue</a>
    </div>
</x-super-admin.auth-layout>
