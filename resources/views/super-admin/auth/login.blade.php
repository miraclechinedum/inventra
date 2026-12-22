<x-super-admin.auth-layout title="Platform sign in">
    <h1>Platform sign in</h1>
    <p>For DANCHO RESOURCE LTD platform administrators. Business accounts sign in at <a class="sa-link" href="{{ route('login') }}">the Inventra sign-in page</a>.</p>

    @if(session('status'))<div class="sa-flash sa-flash-auth" role="status">{{ session('status') }}</div>@endif

    <form method="POST" action="{{ route('super-admin.login.store') }}" class="sa-form" novalidate>
        @csrf
        <div class="sa-field">
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')<p id="email-error" class="sa-error">{{ $message }}</p>@enderror
        </div>
        <div class="sa-field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
            @error('password')<p id="password-error" class="sa-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="sa-button">Continue</button>
    </form>
    <p class="sa-auth-note">Two-factor authentication is required for every platform sign-in.</p>
</x-super-admin.auth-layout>
