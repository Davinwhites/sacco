@extends('layouts.public')

@section('title', 'Privacy notice')
@section('description', 'Privacy information for members using the SACCO online member portal.')

@section('content')
    <section class="policy-hero">
        <span class="public-section-kicker">YOUR INFORMATION MATTERS</span>
        <h1>Privacy <em>notice</em></h1>
        <p>This draft explains how the member portal is intended to handle personal information. The SACCO must verify and approve it before public launch.</p>
        <span class="policy-draft-badge">DRAFT — SACCO AND LEGAL REVIEW REQUIRED</span>
    </section>
    <article class="policy-content">
        <aside class="policy-placeholder"><strong>Publication is not ready.</strong> Confirm the registered SACCO legal entity, jurisdiction, controller/processor responsibilities, legal bases, retention periods, providers, and member-rights process. This template is not legal advice and makes no claim of regulatory compliance.</aside>
        <p class="policy-updated">Last reviewed: Not yet approved</p>

        <h2>1. Who is responsible</h2>
        <p>The registered entity responsible for this member installation is <strong>{{ config('sacco.public.legal_name') }}</strong>, located at {{ config('sacco.public.address') }}. The privacy contact is {{ config('sacco.public.privacy_contact') }}. The SACCO must verify which organization is the data controller and confirm the processor roles before publication.</p>

        <h2>2. Information the portal may use</h2>
        <ul>
            <li>Account identity and contact details, such as name, membership number, and the email address linked to online access.</li>
            <li>Membership and service records, including linked savings account information, transaction history, and loan application or loan status records available in the portal.</li>
            <li>Technical and security information generated when the service is used, such as sign-in times, session information, and security or audit events.</li>
        </ul>
        <p>Only information approved for the relevant purpose should be collected. Do not submit sensitive identity information through this portal unless the SACCO explicitly provides an approved process.</p>

        <h2>3. Why it may be used</h2>
        <p>The SACCO may use information to administer membership and member services, provide authenticated access to a member’s own records, protect accounts, detect misuse, maintain financial and audit records, respond to inquiries, and meet obligations that apply to the SACCO. The SACCO must document the applicable legal basis and purposes before publication.</p>

        <h2>4. Access, sharing, and service providers</h2>
        <p>Access should be limited to authorized personnel who need it for their duties. Information may be handled by hosting, email, backup, or other service providers only under arrangements approved by the SACCO. The SACCO must identify its actual providers, locations, safeguards, and any permitted disclosures before this notice is finalized.</p>

        <h2>5. Security and your responsibilities</h2>
        <p>The portal uses individual accounts and access controls. No online service can promise absolute security. Choose a unique password, keep it private, sign out on shared devices, and notify the SACCO promptly if you suspect unauthorized access. The SACCO should maintain documented access, incident-response, backup, and recovery procedures.</p>

        <h2>6. Retention</h2>
        <p>Records should be retained only for periods approved under the SACCO’s legal, financial, operational, and archival requirements. The SACCO must insert its actual retention schedule and explain how deletion or secure archival requests are handled.</p>

        <h2>7. Your requests and concerns</h2>
        <p>Depending on the law that applies, members may have rights to request access to, correction of, or other action concerning their personal information. Contact {{ config('sacco.public.privacy_contact') }} to ask how to make a request. The SACCO must add identity-verification steps, response times, applicable exceptions, and the correct supervisory-authority contact before launch.</p>

        <h2>8. Cookies, changes, and contact</h2>
        <p>The sign-in service uses session technologies needed to authenticate users and protect accounts. The SACCO must confirm the actual cookie configuration and add any additional analytics or third-party technology before publishing this notice. Material changes should be communicated through an approved channel.</p>
        <p>General contact details: {{ config('sacco.public.phone') }} · {{ config('sacco.public.email') }} · {{ config('sacco.public.address') }}.</p>
        <a class="public-inline-link" href="{{ route('home') }}">← Return to home</a>
    </article>
@endsection
