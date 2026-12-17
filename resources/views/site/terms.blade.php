@php
    $company = config('company');
    $updated = \Illuminate\Support\Carbon::parse($company['legal_updated_at'])->format('j F Y');
    $sections = [
        'agreement' => 'About these terms',
        'service' => 'The service',
        'accounts' => 'Accounts and responsibilities',
        'your-data' => 'Your business data',
        'plans' => 'Plans, trials and payment',
        'whatsapp' => 'WhatsApp features',
        'acceptable-use' => 'Acceptable use',
        'intellectual-property' => 'Intellectual property',
        'availability' => 'Service availability',
        'suspension' => 'Suspension and termination',
        'disclaimers' => 'Disclaimers',
        'liability' => 'Limitation of liability',
        'changes' => 'Changes to these terms',
        'disputes' => 'Governing law and disputes',
        'contact' => 'Contact us',
    ];
@endphp
<x-site-layout
    title="Terms of Service"
    description="The terms that govern use of the Inventra business operations platform, operated by DANCHO RESOURCE LTD.">

    <section class="site-hero" aria-labelledby="terms-title">
        <div class="home-shell">
            <p class="home-eyebrow">Legal</p>
            <h1 id="terms-title">Terms of Service</h1>
            <p class="site-lead">
                These terms govern your use of {{ $company['product_name'] }}, a business operations platform owned and
                operated by {{ $company['legal_name'] }}.
            </p>
            <p class="site-meta">Last updated: <time datetime="{{ $company['legal_updated_at'] }}">{{ $updated }}</time></p>
        </div>
    </section>

    <div class="home-shell site-body site-body-legal">
        <nav class="site-toc" aria-label="On this page">
            <h2>On this page</h2>
            <ol>
                @foreach ($sections as $id => $label)
                    <li><a href="#{{ $id }}">{{ $label }}</a></li>
                @endforeach
            </ol>
        </nav>

        <article class="site-prose">
            <section id="agreement">
                <h2>1. About these terms</h2>
                <p>
                    These Terms of Service (“Terms”) are an agreement between you and <strong>{{ $company['legal_name'] }}</strong>
                    (“we”, “us”, “our”), a company registered in {{ $company['country'] }}, which owns and operates
                    {{ $company['product_name'] }} (the “Service”).
                </p>
                <p>
                    If you register a business or use the Service on behalf of a business, you accept these Terms for that
                    business and confirm that you have authority to do so. In these Terms, “you” means you and that business.
                    If you do not agree to these Terms, do not use the Service. Our <a href="{{ route('privacy') }}">Privacy Policy</a>
                    explains how we handle personal data.
                </p>
            </section>

            <section id="service">
                <h2>2. The service</h2>
                <p>
                    {{ $company['product_name'] }} is a web-based workspace for recording a business’s inventory, sales,
                    payments, returns, refunds, customers, suppliers, purchases and expenses, and for viewing operational
                    reports. Businesses can optionally connect their own WhatsApp Business account to send messages to
                    customers who have agreed to receive them.
                </p>
                <p>
                    The Service keeps operational records. It is not accounting, tax or financial advisory software, and it
                    does not calculate profit, cost of goods sold or tax. You remain responsible for your own bookkeeping,
                    accounting and tax obligations.
                </p>
            </section>

            <section id="accounts">
                <h2>3. Accounts and responsibilities</h2>
                <ul>
                    <li>You must be at least 18 years old and able to enter into a binding contract to register.</li>
                    <li>You must give accurate information when you register, including a valid email address and Nigerian mobile number, and keep it up to date. The person who registers a business must confirm their email address before using it.</li>
                    <li>The person who registers a business becomes its Administrator. Administrators decide who receives staff accounts and which role each person has, and are responsible for removing access when it is no longer needed.</li>
                    <li>Each account is for one person. Keep your password and Quick PIN confidential and do not share accounts.</li>
                    <li>You are responsible for activity carried out through your business’s accounts. Tell us promptly at <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a> if you suspect unauthorised access.</li>
                </ul>
            </section>

            <section id="your-data">
                <h2>4. Your business data</h2>
                <ul>
                    <li>You keep ownership of the information you enter into the Service (“Business Data”). You allow us to host, store, process and display it only as needed to provide, secure and support the Service.</li>
                    <li>You are responsible for the accuracy and lawfulness of your Business Data, including having a lawful basis under the Nigeria Data Protection Act 2023 for the information you record about your customers, suppliers and staff, and for recording customer consent to WhatsApp messages accurately.</li>
                    <li>When we process personal data in your Business Data, we do so on your behalf and in line with our Privacy Policy.</li>
                    <li>Completed transactions, payments, stock movements and audit records are kept as a permanent history and cannot be edited or deleted within the Service. Corrections are made through the correction, void, return and refund features, which record new entries.</li>
                </ul>
            </section>

            <section id="plans">
                <h2>5. Plans, trials and payment</h2>
                <ul>
                    <li>New businesses start on a free trial. The length of the trial and the limits of your plan, such as the number of staff accounts and active products, are shown in the Subscription area of your workspace.</li>
                    <li>We do not currently charge for the Service or collect payment details. Before we introduce paid plans, we will publish the prices and payment terms and tell account holders in advance. You will not be charged unless you choose to subscribe to a paid plan.</li>
                    <li>When a trial ends without an active subscription, a short grace period follows. After that, your workspace becomes read-only: you can still sign in, view your records and export them, but you cannot record new activity until the subscription is active again. Your data is not deleted because a trial or subscription has ended.</li>
                </ul>
            </section>

            <section id="whatsapp">
                <h2>6. WhatsApp features</h2>
                <ul>
                    <li>WhatsApp messaging is optional and requires you to connect your own WhatsApp Business account through Meta. Your use of WhatsApp is also governed by Meta’s terms and policies, including the WhatsApp Business policies, which you must follow.</li>
                    <li>You may send messages only to customers who have agreed to receive them, and you must record any withdrawal of that agreement promptly.</li>
                    <li>Meta decides whether message templates are approved and whether messages are delivered, and may charge you directly for messages under its own pricing. We are not responsible for Meta’s services, decisions or charges.</li>
                </ul>
            </section>

            <section id="acceptable-use">
                <h2>7. Acceptable use</h2>
                <p>You must not, and must not allow anyone else to:</p>
                <ul>
                    <li>use the Service for anything unlawful, fraudulent or misleading, or to record goods or transactions you are not permitted to deal in;</li>
                    <li>send spam or messages to people who have not agreed to receive them;</li>
                    <li>upload content that infringes others’ rights, or that contains malware or harmful code;</li>
                    <li>try to access accounts, businesses or data you are not authorised to access, or get around the Service’s roles, limits or security controls;</li>
                    <li>probe, scan or test the Service for vulnerabilities, or interfere with or overload it, without our written permission;</li>
                    <li>copy, modify, reverse engineer or resell the Service, except where the law expressly allows it; or</li>
                    <li>use automated tools to access the Service other than through features we provide.</li>
                </ul>
            </section>

            <section id="intellectual-property">
                <h2>8. Intellectual property</h2>
                <p>
                    The Service, including its software, design, text and the {{ $company['product_name'] }} name and logo,
                    belongs to {{ $company['legal_name'] }} or its licensors. While you comply with these Terms, we give you a
                    limited, non-exclusive, non-transferable right to use the Service for your business’s internal operations.
                    These Terms do not give you any other rights in the Service. If you send us feedback or suggestions, we may
                    use them without any obligation to you.
                </p>
            </section>

            <section id="availability">
                <h2>9. Service availability</h2>
                <p>
                    We work to keep the Service available and reliable, but it is provided on an “as available” basis and we do
                    not guarantee that it will be uninterrupted or error-free. We may need to carry out maintenance, and the
                    Service may be affected by events outside our control, such as internet, hosting or third-party outages.
                    We may change, add or remove features over time; if we remove a significant feature you rely on, we will
                    give reasonable notice where we can. We recommend that you regularly export the records you need.
                </p>
            </section>

            <section id="suspension">
                <h2>10. Suspension and termination</h2>
                <ul>
                    <li>You may stop using the Service at any time. To close your business account, email us at <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a> from the Administrator’s email address.</li>
                    <li>We may suspend or restrict access to the Service, or to particular accounts, if you breach these Terms, if your use creates a security or legal risk for us or other users, or if we are required to by law. Where reasonable, we will tell you first and give you a chance to fix the problem.</li>
                    <li>When an account is closed or terminated, access ends. We handle the remaining data as described in our Privacy Policy, including deleting or anonymising it on request unless we must keep it by law.</li>
                    <li>Sections that by their nature should continue after termination, including sections 4, 8, 11, 12 and 14, continue to apply.</li>
                </ul>
            </section>

            <section id="disclaimers">
                <h2>11. Disclaimers</h2>
                <p>
                    Reports and figures in the Service are based on the information you and your staff enter. To the extent
                    permitted by law, the Service is provided without warranties of any kind beyond those set out in these
                    Terms, and we do not warrant that it is suitable for any particular purpose.
                </p>
            </section>

            <section id="liability">
                <h2>12. Limitation of liability</h2>
                <ul>
                    <li>To the extent permitted by law, we are not liable for indirect or consequential loss, or for loss of profits, revenue, business or goodwill, arising from your use of, or inability to use, the Service.</li>
                    <li>To the extent permitted by law, our total liability arising from or in connection with the Service is limited to the amount you paid us for the Service in the twelve months before the event giving rise to the claim.</li>
                    <li>Nothing in these Terms limits or excludes any liability that cannot be limited or excluded under Nigerian law.</li>
                </ul>
            </section>

            <section id="changes">
                <h2>13. Changes to these terms</h2>
                <p>
                    We may update these Terms as the Service changes. We will change the “Last updated” date above, and if a
                    change is significant we will let account holders know before it takes effect. If you continue to use the
                    Service after a change takes effect, the updated Terms apply.
                </p>
            </section>

            <section id="disputes">
                <h2>14. Governing law and disputes</h2>
                <p>
                    These Terms are governed by the laws of the Federal Republic of Nigeria. If you have a concern or dispute,
                    please contact us first so that we can try to resolve it informally. If it is not resolved within 30 days,
                    either party may refer the dispute to the courts of Lagos State, Nigeria.
                </p>
            </section>

            <section id="contact">
                <h2>15. Contact us</h2>
                <address class="site-contact">
                    <strong>{{ $company['legal_name'] }}</strong>
                    @foreach ($company['registered_office'] as $line)
                        <span>{{ $line }}</span>
                    @endforeach
                    <span>Email: <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a></span>
                    <span>Phone: <a href="tel:{{ $company['phone'] }}">{{ $company['phone_display'] }}</a></span>
                </address>
            </section>
        </article>
    </div>
</x-site-layout>
