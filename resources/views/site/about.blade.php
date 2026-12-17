@php
    $company = config('company');
@endphp
<x-site-layout
    title="About us"
    description="Inventra is a business operations platform for growing trading and retail businesses in Nigeria, developed, owned and operated by DANCHO RESOURCE LTD.">

    <section class="site-hero" aria-labelledby="about-title">
        <div class="home-shell">
            <p class="home-eyebrow">About us</p>
            <h1 id="about-title">About Inventra</h1>
            <p class="site-lead">
                Inventra is a business operations platform for growing trading and retail businesses. It is
                developed, owned and operated by {{ $company['legal_name'] }}, a company registered in {{ $company['country'] }}.
            </p>
        </div>
    </section>

    <div class="home-shell site-body">
        <article class="site-prose">
            <section aria-labelledby="what-title">
                <h2 id="what-title">What Inventra is</h2>
                <p>
                    Inventra is a web-based workspace where a business keeps its stock, sales, customers, suppliers,
                    purchases, expenses and day-to-day operational reports together. Everything is recorded once and
                    stays connected: recording a sale updates the stock it sold, the customer it was sold to and the
                    payment that was received.
                </p>
            </section>

            <section aria-labelledby="problems-title">
                <h2 id="problems-title">The problems it solves</h2>
                <ul>
                    <li><strong>Stock that doesn't match the shelf.</strong> Every stock change is recorded as a movement with a reason, so current stock levels can be trusted and low-stock items are flagged.</li>
                    <li><strong>Sales kept in notebooks and spreadsheets.</strong> Sales are recorded in one place with printable receipts, payments, part-payments, returns and refunds.</li>
                    <li><strong>Outstanding balances that are hard to follow.</strong> Amounts customers still owe are tracked against each sale until they are settled.</li>
                    <li><strong>Unclear responsibility across staff.</strong> Administrators, Managers and Sales Representatives each see and do only what their role allows, and important actions are kept in an audit trail.</li>
                    <li><strong>Scattered customer communication.</strong> Businesses can optionally connect their own WhatsApp Business account to send messages to customers who have agreed to receive them.</li>
                </ul>
            </section>

            <section aria-labelledby="who-title">
                <h2 id="who-title">Who it is designed for</h2>
                <p>
                    Inventra is designed for small and growing trading, retail and wholesale businesses in Nigeria, such as
                    shops and distributors selling auto parts, building materials, electronics and phones, fashion and
                    clothing, food and groceries, health and pharmacy products, and home and furniture goods.
                </p>
                <p>
                    It is used by the people who run those businesses day to day: owners and administrators who need the
                    full picture, managers who run operations, and sales representatives who serve customers at the counter.
                </p>
                <p>
                    Inventra keeps operational records. It is not accounting or tax software and does not calculate profit,
                    cost of goods sold or tax.
                </p>
            </section>
        </article>

        <aside class="site-card" aria-labelledby="operator-title">
            <h2 id="operator-title">Who operates Inventra</h2>
            <p>
                Inventra is a product developed, owned and operated by <strong>{{ $company['legal_name'] }}</strong>,
                a company registered in {{ $company['country'] }}.
            </p>
            <dl>
                <dt>Legal name</dt>
                <dd>{{ $company['legal_name'] }}</dd>
                <dt>Registered office</dt>
                <dd>
                    <address>
                        @foreach ($company['registered_office'] as $line)
                            <span>{{ $line }}</span>
                        @endforeach
                    </address>
                </dd>
                <dt>Email</dt>
                <dd><a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></dd>
                <dt>Phone</dt>
                <dd><a href="tel:{{ $company['phone'] }}">{{ $company['phone_display'] }}</a></dd>
                <dt>Website</dt>
                <dd><a href="{{ $company['website'] }}">{{ preg_replace('#^https?://#', '', $company['website']) }}</a></dd>
            </dl>
        </aside>
    </div>
</x-site-layout>
