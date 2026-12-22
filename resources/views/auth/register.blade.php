<x-auth-layout title="Create your Inventra account" subtitle="Set up your business in under a minute. You can add everything else later.">
    {{-- Identity only. The Business, the owner's Administrator role and every default are assigned
         by the server; nothing here can choose them. --}}
    @php
        $phoneRegions = \App\Support\AccountPhone::regions();
        $phoneCountry = \App\Support\OldInput::scalar('phone_country', \App\Support\AccountPhone::DEFAULT_REGION);
        $phoneCountry = \App\Support\AccountPhone::isSupportedRegion($phoneCountry) ? $phoneCountry : \App\Support\AccountPhone::DEFAULT_REGION;
    @endphp
    <form method="POST" action="{{ route('register.store') }}" class="inventra-login-form inventra-register-form" x-data="signupForm" x-on:submit="submitting = true" x-on:input="clearError" x-on:change="clearError" x-on:keydown.enter="advance" novalidate>
        @csrf

        <p class="inventra-auth-eyebrow">Your details</p>
        <label class="inventra-login-field"><span>Full name</span><span class="inventra-login-control"><input name="owner_name" @error('owner_name') aria-invalid="true" @enderror value="{{ \App\Support\OldInput::scalar('owner_name') }}" placeholder="Ada Obi" autocomplete="name" maxlength="255" required autofocus></span>@error('owner_name')<small>{{ $message }}</small>@enderror</label>
        <div class="inventra-register-row">
            <label class="inventra-login-field"><span>Email</span><span class="inventra-login-control"><img src="{{ asset('images/figma/auth-mail.svg') }}" alt=""><input type="email" name="email" @error('email') aria-invalid="true" @enderror value="{{ \App\Support\OldInput::scalar('email') }}" placeholder="you@business.com" autocomplete="email" maxlength="255" required></span>@error('email')<small>{{ $message }}</small>@enderror</label>
            {{-- `for` names the number, so the label never lands on the country list it also wraps. --}}
            <label class="inventra-login-field" for="signup-phone"><span>Phone</span><span class="inventra-login-control inventra-phone-control"><span class="inventra-phone-country"><span class="inventra-phone-dial" aria-hidden="true" x-text="dial">{{ $phoneCountry }} {{ $phoneRegions[$phoneCountry]['dial'] }}</span><select name="phone_country" x-ref="country" x-on:change="syncDial" aria-label="Country code" autocomplete="tel-country-code">@foreach($phoneRegions as $code => $region)<option value="{{ $code }}" data-dial="{{ $region['dial'] }}" @selected($code === $phoneCountry)>{{ $region['name'] }} ({{ $region['dial'] }})</option>@endforeach</select></span><input id="signup-phone" type="tel" name="phone" @error('phone') aria-invalid="true" @enderror value="{{ \App\Support\OldInput::scalar('phone') }}" placeholder="803 000 0000" autocomplete="tel" inputmode="tel" maxlength="24" required></span>@error('phone_country')<small>{{ $message }}</small>@enderror @error('phone')<small>{{ $message }}</small>@enderror</label>
        </div>
        <div class="inventra-register-row">
            <label class="inventra-login-field"><span>Password</span><span class="inventra-login-control"><img src="{{ asset('images/figma/auth-lock.svg') }}" alt=""><input name="password" @error('password') aria-invalid="true" @enderror x-bind:type="reveal ? 'text' : 'password'" placeholder="At least 8 characters" autocomplete="new-password" required><button type="button" x-on:click="toggleReveal" aria-label="Show or hide password" x-bind:data-tooltip="reveal ? 'Hide password' : 'Show password'"><img src="{{ asset('images/figma/auth-eye.svg') }}" alt=""></button></span>@error('password')<small>{{ $message }}</small>@enderror</label>
            <label class="inventra-login-field"><span>Confirm password</span><span class="inventra-login-control"><img src="{{ asset('images/figma/auth-lock.svg') }}" alt=""><input name="password_confirmation" x-bind:type="reveal ? 'text' : 'password'" placeholder="Repeat your password" autocomplete="new-password" required></span></label>
        </div>

        <p class="inventra-auth-eyebrow">Business</p>
        <label class="inventra-login-field"><span>Business name</span><span class="inventra-login-control"><input name="business_name" @error('business_name') aria-invalid="true" @enderror value="{{ \App\Support\OldInput::scalar('business_name') }}" placeholder="Obi Auto Parts" autocomplete="organization" maxlength="150" enterkeyhint="go" required></span>@error('business_name')<small>{{ $message }}</small>@enderror</label>

        <button type="submit" class="inventra-sign-in" x-bind:disabled="submitting"><span x-show="! submitting">Create account</span><span x-cloak x-show="submitting">Creating your account…</span></button>
    </form>
    <p class="inventra-auth-switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
    <p class="inventra-auth-legal">By creating an account you agree to the <a href="{{ route('terms') }}">Terms of Service</a> and confirm you have read the <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
</x-auth-layout>
