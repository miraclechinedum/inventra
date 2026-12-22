<x-auth-layout title="Registration is closed" subtitle="New businesses can't sign up for Inventra right now.">
    <p class="inventra-auth-switch">Existing accounts are not affected. <a href="{{ route('login') }}" class="inventra-forgot-link">Sign in</a></p>
    @if ($supportEmail || $supportPhone)
        <p class="inventra-auth-switch">
            To ask about an account, contact Inventra support
            @if ($supportEmail)at <a href="mailto:{{ $supportEmail }}" class="inventra-forgot-link">{{ $supportEmail }}</a>@endif
            @if ($supportEmail && $supportPhone) or @endif
            @if ($supportPhone)<a href="tel:{{ $supportPhone }}" class="inventra-forgot-link">{{ $supportPhone }}</a>@endif.
        </p>
    @endif
</x-auth-layout>
