@php
    $company = config('company');
@endphp
<footer class="home-footer">
    <div class="home-shell">
        <div class="home-footer-grid">
            <div class="home-footer-brand">
                <a href="{{ route('home') }}" class="home-footer-lockup" aria-label="Inventra home">
                    <span><img src="{{ asset('images/figma/auth-logo-mark.png') }}" alt=""></span>
                    <strong>inventra</strong>
                </a>
                <p>A business operations workspace for growing trading and retail businesses — inventory, sales, customers, purchasing, expenses and operational reports in one place.</p>
                <p class="home-footer-owner">
                    {{ $company['product_name'] }} is a product owned and operated by
                    <strong>{{ $company['legal_name'] }}</strong>, a company registered in {{ $company['country'] }}.
                </p>
            </div>

            <div class="home-footer-col">
                <h2>Company</h2>
                <ul>
                    <li><a href="{{ route('about') }}">About us</a></li>
                    <li><a href="{{ route('privacy') }}">Privacy Policy</a></li>
                    <li><a href="{{ route('terms') }}">Terms of Service</a></li>
                </ul>
            </div>

            <div class="home-footer-col">
                <h2>Product</h2>
                <ul>
                    <li><a href="{{ route('home') }}#features">Features</a></li>
                    <li><a href="{{ route('register') }}">Get started</a></li>
                    <li><a href="{{ route('login') }}">Sign in</a></li>
                </ul>
            </div>

            <div class="home-footer-col home-footer-contact">
                <h2>Contact</h2>
                <address>
                    <span class="home-footer-label">Registered office</span>
                    @foreach ($company['registered_office'] as $line)
                        <span>{{ $line }}</span>
                    @endforeach
                    <span class="home-footer-label">Email</span>
                    <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>
                    <span class="home-footer-label">Phone</span>
                    <a href="tel:{{ $company['phone'] }}">{{ $company['phone_display'] }}</a>
                </address>
            </div>
        </div>

        <div class="home-footer-base">
            <p>&copy; {{ now(config('business.timezone'))->year }} {{ $company['legal_name'] }}. All rights reserved.</p>
            <p>Operational records only. No profit, cost-of-goods or tax accounting.</p>
        </div>
    </div>
</footer>
