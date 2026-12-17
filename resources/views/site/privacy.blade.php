@php
    $company = config('company');
    $updated = \Illuminate\Support\Carbon::parse($company['legal_updated_at'])->format('j F Y');
    $sections = [
        'who-we-are' => 'Who we are',
        'our-role' => 'Our role and the data we are responsible for',
        'information-we-collect' => 'Information we collect',
        'how-we-use' => 'How we use information',
        'legal-bases' => 'Lawful bases for processing',
        'whatsapp' => 'WhatsApp messaging',
        'sharing' => 'Who we share information with',
        'transfers' => 'Transfers outside Nigeria',
        'retention' => 'How long we keep information',
        'security' => 'How we protect information',
        'your-rights' => 'Your rights',
        'children' => 'Children',
        'changes' => 'Changes to this policy',
        'contact' => 'Contact us',
    ];
@endphp
<x-site-layout
    title="Privacy Policy"
    description="How DANCHO RESOURCE LTD collects, uses, stores, shares and protects personal and business information on the Inventra platform, and your rights under the Nigeria Data Protection Act 2023.">

    <section class="site-hero" aria-labelledby="privacy-title">
        <div class="home-shell">
            <p class="home-eyebrow">Legal</p>
            <h1 id="privacy-title">Privacy Policy</h1>
            <p class="site-lead">
                This policy explains how {{ $company['legal_name'] }} collects, uses, stores, shares and protects
                personal and business information when you use {{ $company['product_name'] }} and this website.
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
            <section id="who-we-are">
                <h2>1. Who we are</h2>
                <p>
                    {{ $company['product_name'] }} is a business operations platform owned and operated by
                    <strong>{{ $company['legal_name'] }}</strong> (“we”, “us”, “our”), a company registered in
                    {{ $company['country'] }}, with its registered office at {{ implode(', ', $company['registered_office']) }}.
                </p>
                <p>
                    We process personal data in accordance with the Nigeria Data Protection Act 2023 (“NDPA”) and the
                    regulations and guidance issued by the Nigeria Data Protection Commission (“NDPC”). You can contact us
                    about this policy or your personal data at <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>.
                </p>
            </section>

            <section id="our-role">
                <h2>2. Our role and the data we are responsible for</h2>
                <p>Our role depends on whose information it is:</p>
                <ul>
                    <li>
                        <strong>We are the data controller</strong> for information about the people who register for and
                        sign in to {{ $company['product_name'] }} (business owners and their staff), for technical and
                        security information generated when the service is used, and for correspondence you send us.
                    </li>
                    <li>
                        <strong>We act as a data processor</strong> for the records a subscribing business keeps in
                        {{ $company['product_name'] }} about its own customers, suppliers and transactions. The business
                        decides what it records and why, and it is the data controller for that information. We process it
                        only to provide the service to that business.
                    </li>
                </ul>
                <p>
                    If you are a customer or supplier of a business that uses {{ $company['product_name'] }}, please contact
                    that business first about your information. We will support the business in responding to your request.
                </p>
            </section>

            <section id="information-we-collect">
                <h2>3. Information we collect</h2>

                <h3>3.1 When a business signs up</h3>
                <p>
                    To create a business account we collect the owner’s full name, email address, Nigerian mobile phone
                    number, a password and the business name. Passwords are never stored in readable form; we store only a
                    one-way hash of them. We send an email to confirm the owner’s email address.
                </p>

                <h3>3.2 Staff accounts</h3>
                <p>
                    A business Administrator can create accounts for staff. For each staff member we collect their name,
                    email address, role (Manager or Sales Representative) and, optionally, a phone number. Staff may add a
                    profile photo and may set an optional four-digit Quick PIN, which is stored only as a one-way hash.
                    Users can update their own name, email address, phone number and photo.
                </p>

                <h3>3.3 Business profile</h3>
                <p>
                    Administrators can record the business’s name, phone number, address, logo, business type, tax number,
                    receipt footer text and a phone number to receive low-stock WhatsApp alerts. These details appear on the
                    business’s receipts and documents.
                </p>

                <h3>3.4 Records a business keeps in {{ $company['product_name'] }}</h3>
                <p>Businesses use {{ $company['product_name'] }} to record their operations, which may include:</p>
                <ul>
                    <li><strong>Customers:</strong> name, phone number, WhatsApp number, email address, address, city, tags, notes, photo, and whether the customer has agreed to receive WhatsApp messages (with the dates of that agreement or its withdrawal).</li>
                    <li><strong>Suppliers:</strong> name, contact person, phone number, email address, address, city and notes.</li>
                    <li><strong>Transactions:</strong> products and prices, stock movements, sales, payments, returns, refunds, discounts, purchases and expenses (including payee names and reference numbers), together with the name of the staff member who recorded each one.</li>
                    <li><strong>Images:</strong> product images, staff and customer photos and the business logo.</li>
                </ul>
                <p>
                    Uploaded images are stored as they are uploaded. We do not currently remove embedded image metadata
                    (such as camera details or location information), so please remove it before uploading if you do not
                    want it kept.
                </p>

                <h3>3.5 Information collected automatically</h3>
                <ul>
                    <li><strong>Sign-in sessions:</strong> while you are signed in, we store your session together with your IP address and your browser’s user-agent string.</li>
                    <li><strong>Security events:</strong> we record sign-ins, failed sign-in attempts, account lockouts, sign-outs, password resets, email verification and changes to accounts and roles, with the time, IP address and user-agent string. We also store the time and IP address of each user’s most recent sign-in.</li>
                    <li><strong>Audit trail:</strong> important business actions (for example recording a sale, changing a customer’s details or changing WhatsApp consent) are recorded with the staff member who performed them, the time, the IP address and the user-agent string.</li>
                </ul>

                <h3>3.6 Cookies</h3>
                <p>
                    We use only cookies that are needed for the service to work: a session cookie that keeps you signed in,
                    and a security cookie that protects forms against cross-site request forgery. We do not use advertising
                    cookies, and we do not use third-party analytics or tracking tools on this website or in the
                    application. Fonts are served from our own servers.
                </p>

                <h3>3.7 Connecting WhatsApp</h3>
                <p>
                    If an Administrator chooses to connect the business’s WhatsApp Business account, the connection is made
                    through Meta’s Embedded Signup. During that step the Administrator’s browser loads Meta’s JavaScript
                    SDK from Meta, and Meta’s own privacy policy applies to what Meta collects. We store the WhatsApp
                    Business account and phone number identifiers, the display phone number, the verified business name and
                    an access token, which is stored encrypted.
                </p>

                <h3>3.8 When you contact us</h3>
                <p>If you email or call us, we keep the information you give us so that we can respond.</p>
            </section>

            <section id="how-we-use">
                <h2>4. How we use information</h2>
                <ul>
                    <li>To provide {{ $company['product_name'] }}: creating and running business workspaces, recording and displaying business records, producing receipts, documents, exports and reports.</li>
                    <li>To sign you in and keep accounts secure: verifying passwords, limiting repeated sign-in attempts, locking accounts after repeated failures, detecting misuse and investigating security incidents.</li>
                    <li>To send service emails, such as email address verification and password reset links.</li>
                    <li>To send WhatsApp messages that a business has chosen to enable, as described in section 6.</li>
                    <li>To show in-app operational notifications, such as low-stock warnings, to the staff roles that receive them.</li>
                    <li>To manage your plan and trial period.</li>
                    <li>To respond to enquiries and support requests, and to comply with our legal obligations.</li>
                </ul>
                <p>
                    We do not sell personal data, we do not use it for advertising, and we do not make decisions about you
                    based solely on automated processing that produce legal or similarly significant effects.
                </p>
            </section>

            <section id="legal-bases">
                <h2>5. Lawful bases for processing</h2>
                <p>Under the NDPA we rely on the following lawful bases:</p>
                <ul>
                    <li><strong>Contract:</strong> to provide the service a business has signed up for and to manage its users’ accounts.</li>
                    <li><strong>Legitimate interests:</strong> to keep the service secure, prevent misuse, and maintain reliable audit and transaction records, where those interests are not overridden by your rights.</li>
                    <li><strong>Consent:</strong> for WhatsApp messages to a business’s customers. The business records each customer’s agreement, and a customer can withdraw it at any time.</li>
                    <li><strong>Legal obligation:</strong> where we must keep or disclose information to comply with the law.</li>
                </ul>
            </section>

            <section id="whatsapp">
                <h2>6. WhatsApp messaging</h2>
                <p>
                    WhatsApp messaging is optional and switched off by default. A business can enable it only after
                    connecting its own WhatsApp Business account. Messages are sent through Meta’s WhatsApp Business
                    Platform using templates approved by Meta.
                </p>
                <ul>
                    <li>Messages are sent to a customer only if the customer record is active, the business has recorded that the customer agreed to receive WhatsApp messages, and that agreement has not been withdrawn. Changing a customer’s phone number clears their recorded agreement.</li>
                    <li>Depending on the messages a business enables, we send Meta the recipient’s phone number and the message content, such as the customer’s name, the business name, a sale total and any balance due, or a pickup reminder.</li>
                    <li>Low-stock alerts, if enabled, are sent to the phone number the business set for alerts and include the product name and stock level.</li>
                    <li>Meta sends us delivery status updates (for example sent, delivered, read or failed), which we store with the message record.</li>
                </ul>
                <p>
                    A customer who no longer wants WhatsApp messages from a business should tell that business, which can
                    record the withdrawal in {{ $company['product_name'] }}. Meta processes message data under its own terms
                    and privacy policy.
                </p>
            </section>

            <section id="sharing">
                <h2>7. Who we share information with</h2>
                <p>We share information only as needed to run the service:</p>
                <ul>
                    <li><strong>Within a business:</strong> staff of a business see that business’s information according to their role. Information of one business is kept separate from other businesses.</li>
                    <li><strong>Hosting provider:</strong> the company that hosts our servers and database stores the information on our behalf.</li>
                    <li><strong>Email delivery provider:</strong> the provider we use to send verification and password reset emails receives the recipient’s email address and the email content.</li>
                    <li><strong>Meta Platforms:</strong> when a business connects WhatsApp and enables messages, as described in section 6.</li>
                    <li><strong>Authorities:</strong> where we are required to by law, regulation or a valid legal request, or where necessary to protect the rights, safety or property of our users or others.</li>
                </ul>
            </section>

            <section id="transfers">
                <h2>8. Transfers outside Nigeria</h2>
                <p>
                    Some of our service providers, including Meta, may process information outside Nigeria. Where personal
                    data is transferred outside Nigeria, we will take the steps required by the NDPA to ensure it continues
                    to be adequately protected.
                </p>
            </section>

            <section id="retention">
                <h2>9. How long we keep information</h2>
                <ul>
                    <li><strong>Account and business records</strong> are kept for as long as the business account exists.</li>
                    <li><strong>Transaction and audit records</strong> (sales, payments, returns, refunds, stock movements, purchases, expenses and the audit trail) are kept as permanent business records. They cannot be edited or deleted from within the application, because businesses rely on them as a complete history; corrections are recorded as new entries.</li>
                    <li><strong>Staff, customer and supplier records</strong> are deactivated rather than deleted, so that past transactions remain accurate.</li>
                    <li><strong>Security event records</strong> are deleted automatically after 90 days.</li>
                    <li><strong>Sign-in sessions</strong> expire after 2 hours of inactivity, and password reset links expire after 60 minutes.</li>
                </ul>
                <p>
                    If a business closes its account, it can ask us to delete or anonymise its information. We will do so
                    unless we are required by law to keep it, or need it to establish, exercise or defend legal claims.
                </p>
            </section>

            <section id="security">
                <h2>10. How we protect information</h2>
                <ul>
                    <li>Passwords and Quick PINs are stored only as one-way hashes, and the WhatsApp access token is stored encrypted.</li>
                    <li>Access is controlled by role (Administrator, Manager and Sales Representative) and checked on our servers, and each business’s information is kept separate from every other business.</li>
                    <li>Accounts are locked temporarily after five consecutive failed sign-in attempts, and sign-in, sign-up and password reset requests are rate-limited.</li>
                    <li>Forms are protected against cross-site request forgery, sessions are renewed when you sign in, and administrators can sign out a staff member’s sessions.</li>
                    <li>Uploaded files are stored outside the public web folder under random file names, and are shown only to signed-in users who are allowed to see them.</li>
                    <li>The website and application are served over encrypted HTTPS connections.</li>
                </ul>
                <p>
                    No method of transmission or storage is completely secure. If a personal data breach occurs that is
                    likely to put your rights at risk, we will notify the NDPC and affected individuals as required by the NDPA.
                </p>
            </section>

            <section id="your-rights">
                <h2>11. Your rights</h2>
                <p>Subject to the conditions in the NDPA, you have the right to:</p>
                <ul>
                    <li>be informed about how your personal data is used, and obtain a copy of it;</li>
                    <li>have inaccurate or incomplete personal data corrected;</li>
                    <li>have your personal data deleted, or its use restricted, where there is no lawful reason to continue;</li>
                    <li>object to processing based on legitimate interests;</li>
                    <li>receive your personal data in a commonly used, machine-readable format;</li>
                    <li>withdraw consent at any time, without affecting processing that took place before; and</li>
                    <li>lodge a complaint with the Nigeria Data Protection Commission.</li>
                </ul>
                <p>
                    Signed-in users can update their own name, email address, phone number and photo from their profile, and
                    businesses can export customer and sales records from the application. For any other request, email us at
                    <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>. We may need to confirm your identity
                    before acting on a request. If your information was entered by a business that uses
                    {{ $company['product_name'] }}, we may refer your request to that business.
                </p>
            </section>

            <section id="children">
                <h2>12. Children</h2>
                <p>
                    {{ $company['product_name'] }} is a tool for businesses and is not intended for anyone under 18. We do
                    not knowingly create accounts for children. If you believe a child has registered, please contact us.
                </p>
            </section>

            <section id="changes">
                <h2>13. Changes to this policy</h2>
                <p>
                    We may update this policy as {{ $company['product_name'] }} changes. We will change the “Last updated”
                    date above, and if a change is significant we will let account holders know before it takes effect.
                </p>
            </section>

            <section id="contact">
                <h2>14. Contact us</h2>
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
