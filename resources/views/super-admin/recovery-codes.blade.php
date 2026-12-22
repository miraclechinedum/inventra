<x-super-admin.layout title="New recovery codes" eyebrow="Security & Audit">
    <section class="sa-card">
        <div class="sa-card-body">
            <p>Your earlier recovery codes no longer work. Each of these signs you in once if you lose your authenticator app.</p>
            <ul class="sa-codes" aria-label="Recovery codes">
                @foreach($codes as $code)<li>{{ $code }}</li>@endforeach
            </ul>
            <p class="sa-warning">This is the only time these codes are shown. Store them somewhere safe and offline, such as a password manager, before you leave this page.</p>
            <div class="sa-form"><a href="{{ route('super-admin.security') }}" class="sa-button">I have saved my codes</a></div>
        </div>
    </section>
</x-super-admin.layout>
