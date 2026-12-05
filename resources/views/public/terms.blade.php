@extends('layouts.public')

@section('title', 'Website terms')
@section('description', 'Draft terms for the SACCO website and authenticated member portal.')

@section('content')
    <section class="policy-hero">
        <span class="public-section-kicker">USING THIS WEBSITE</span>
        <h1>Website <em>terms</em></h1>
        <p>These draft terms describe appropriate use of this online information service. SACCO management and legal counsel must review and approve them before public launch.</p>
        <span class="policy-draft-badge">DRAFT — APPROVAL REQUIRED</span>
    </section>
    <article class="policy-content">
        <aside class="policy-placeholder"><strong>Draft only.</strong> The SACCO must confirm its registered legal name, governing jurisdiction, membership rules, approved service terms, complaint process, and applicable legal notices before publishing.</aside>
        <h2>1. About this service</h2>
        <p>This website provides general information about {{ config('sacco.public.name') }} and secure online access for registered members of the configured SACCO installation. The public website does not create membership, accept applications, or promise approval for any financial product.</p>

        <h2>2. Member accounts</h2>
        <p>Portal access is issued by the SACCO after its own verification process. Keep your credentials private, use your own account, and notify the SACCO if you suspect that someone else has accessed it. Do not use another person’s account or attempt to access records that do not belong to you.</p>

        <h2>3. Information is not an official financial document</h2>
        <p>Information displayed online is a convenience view of records available to the system. It is not a certified account statement, repayment demand, settlement quote, offer of credit, or guarantee of a balance. Contact the SACCO for official documents and confirmation.</p>

        <h2>4. Products and membership</h2>
        <p>Savings, credit, eligibility, fees, rates, collateral, guarantor requirements, and other terms are governed by separate documents and policies approved by the SACCO. Ask the SACCO for current official terms. Website content does not replace those documents.</p>

        <h2>5. Availability and acceptable use</h2>
        <p>The website may be unavailable or changed for maintenance, security, or operational reasons. Do not misuse the service, interfere with its security, upload malicious material, or use it unlawfully. The SACCO should add its approved complaints and service-support process here.</p>

        <h2>6. Privacy and updates</h2>
        <p>Use of member accounts is also covered by the <a href="{{ route('privacy') }}">privacy notice</a>. The SACCO must publish approved, dated terms and communicate material changes using an appropriate channel.</p>

        <h2>7. Contact</h2>
        <p>{{ config('sacco.public.name') }} · {{ config('sacco.public.address') }} · {{ config('sacco.public.phone') }} · {{ config('sacco.public.email') }}.</p>
        <a class="public-inline-link" href="{{ route('home') }}">← Return to home</a>
    </article>
@endsection
