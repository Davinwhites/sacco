@extends('layouts.public')

@section('title', 'Welcome')
@section('description', config('sacco.public.name').' is a digital SACCO management platform built in Uganda. Access the member portal and learn about the current roadmap.')

@section('content')
    <section class="public-hero">
        <div class="public-hero-copy">
            <span class="public-kicker"><span></span> BUILT IN UGANDA · FOR UGANDA</span>
            <h1>Run your SACCO.<br><em>Not your spreadsheets.</em></h1>
            <p>{{ config('sacco.public.name') }} is a digital management platform built for Uganda's SACCOs. Each organization uses its own code and sees only its own member and savings records.</p>
            <div class="public-hero-actions">
                <a class="button button-light" href="#member-login">Member sign in <span aria-hidden="true">→</span></a>
                <a class="public-text-link" href="#about">Get to know us <span aria-hidden="true">↓</span></a>
            </div>
            <div class="public-hero-trust"><span aria-hidden="true">✳</span> {{ config('sacco.public.tagline') }}</div>
        </div>
        <div class="public-hero-art" aria-hidden="true">
            <div class="art-sun"></div><div class="art-hill art-hill-back"></div><div class="art-hill art-hill-front"></div>
            <div class="art-plant art-plant-one">⌁</div><div class="art-plant art-plant-two">⌁</div>
            <div class="art-card"><span>SACCO MANAGEMENT</span><strong>One clear view</strong><small>Member-first digital tools</small></div>
            <span class="art-star art-star-one">✳</span><span class="art-star art-star-two">✦</span>
        </div>
    </section>

    <section class="public-pillars" aria-label="Platform principles">
        <article><span class="pillar-number">01</span><div><strong>Member records</strong><small>Keep member information in one place.</small></div></article>
        <article><span class="pillar-number">02</span><div><strong>Savings visibility</strong><small>Review linked accounts and posted activity.</small></div></article>
        <article><span class="pillar-number">03</span><div><strong>Accountable work</strong><small>Selected actions leave an audit record.</small></div></article>
    </section>

    <section class="public-about section-shell" id="about">
        <div class="section-intro">
            <span class="public-section-kicker">DIGITAL TOOLS FOR MEMBER FINANCE</span>
            <h2>Less paperwork.<br><em>Clearer member service.</em></h2>
        </div>
        <div class="public-about-copy">
            <p>{{ config('sacco.public.name') }} helps a SACCO organize member and savings information through a shared online system. It is built in Uganda for the day-to-day needs of member-focused financial institutions.</p>
            <p>This deployment supports staff-managed member and savings records, configurable registration fields, a linked member portal, loan applications and repayment servicing. Members can view their recorded balances and statements, request loans, and submit savings withdrawals for independent staff approval.</p>
            <a class="public-inline-link" href="#services">See available tools and roadmap <span aria-hidden="true">→</span></a>
        </div>
    </section>

    <section class="public-services" id="services">
        <div class="section-shell">
            <div class="section-intro">
                <span class="public-section-kicker">THE PLATFORM</span>
                <h2>From member records<br><em>to a better overview.</em></h2>
                <p>Current features cover the workflows listed below. Larger finance and administration modules remain on the roadmap.</p>
            </div>
            <div class="service-grid">
                <article class="service-card"><span class="service-icon">↗</span><span class="service-index">AVAILABLE NOW</span><h3>Member & savings records</h3><p>Staff can register members using SACCO-configured optional fields, open savings accounts, and record deposits through controlled workflows.</p></article>
                <article class="service-card"><span class="service-icon">⌂</span><span class="service-index">AVAILABLE NOW</span><h3>Member self-service</h3><p>Linked members can view their recorded savings and loan information, download statements, and submit withdrawal requests for independent approval.</p></article>
                <article class="service-card"><span class="service-icon">↗</span><span class="service-index">AVAILABLE NOW</span><h3>Loan management</h3><p>Members can review repayment estimates and submit loan requests. Staff can review applications, issue approved loans with schedules, and record repayments.</p></article>
                <article class="service-card"><span class="service-icon">◎</span><span class="service-index">SELECTED ACTIONS</span><h3>Activity audit records</h3><p>Implemented staff and savings workflows record selected actions. Comprehensive audit coverage is still in development.</p></article>
            </div>
            <div class="roadmap-card">
                <span class="service-index">PLANNED ROADMAP · NOT AVAILABLE IN THIS BUILD</span>
                <h3>Arrears and penalty handling, automatic reminders, share capital and dividends, bank reconciliation, broader financial statements, and complete audit coverage.</h3>
                <p>Loan estimates are based on current administrator-configured terms and are not approval, a final repayment demand, or a guarantee of funds. Roadmap items require implementation, testing, and SACCO approval.</p>
            </div>
            <p class="public-caution">This development system is not approved for live financial operations. Online figures are a convenience view—not a certified statement, loan approval, or guarantee of funds.</p>
        </div>
    </section>

    <section class="member-login-section" id="member-login">
        <div class="member-login-copy">
            <span class="public-section-kicker">MEMBER PORTAL</span>
            <h2>Your account, <em>within reach.</em></h2>
            <p>Members sign in with their member number and private PIN. First-time setup requires a secure link sent to the email address verified by SACCO staff. New devices require an additional email verification code.</p>
            <div class="login-security-note"><span aria-hidden="true">⌑</span><span><strong>Keep your account safe</strong><small>Choose a private PIN. Never share your PIN or one-time verification codes.</small></span></div>
        </div>
        <div class="member-login-card">
            <span class="public-section-kicker">MEMBER SIGN IN</span>
            <h3>Welcome back</h3>
            <p>Use the member number printed on your SACCO account and your six-digit PIN.</p>
            <form method="post" action="{{ route('member.login') }}" class="form-stack">
                @csrf
                <label>Member number<input name="member_number" value="{{ old('member_number') }}" maxlength="30" autocomplete="username" required></label>
                <label>Six-digit PIN<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" autocomplete="current-password" required></label>
                <button class="button button-primary button-wide" type="submit">Sign in to my account <span aria-hidden="true">→</span></button>
            </form>
            <div class="member-login-help"><a href="{{ route('password.request') }}">Forgot your PIN?</a><span>First time or need a setup link? Contact {{ config('sacco.public.phone') }} or {{ config('sacco.public.email') }}.</span></div>
            <small class="member-login-terms">By signing in, you acknowledge the <a href="{{ route('privacy') }}">privacy notice</a> and <a href="{{ route('terms') }}">website terms</a>.</small>
        </div>
    </section>

    <section class="public-faq section-shell" id="help">
        <div class="section-intro"><span class="public-section-kicker">HERE TO HELP</span><h2>Good to <em>know.</em></h2></div>
        <div class="faq-list">
            <details><summary>How do I become a member?</summary><p>Contact the SACCO for its current membership criteria, application process, required documents, and approved fees. Online sign-up is not available on this website.</p></details>
            <details><summary>How do I get online account access?</summary><p>SACCO staff must verify your identity and link an account to your membership. For your security, never send passwords or identity documents through an unverified channel.</p></details>
            <details><summary>Can I request a loan online?</summary><p>If the SACCO has configured an active loan product, sign in to request an estimated monthly repayment plan. The request is subject to SACCO review; approval here does not disburse funds.</p></details>
            <details><summary>Is the balance shown an official statement?</summary><p>No. The portal displays recorded information and is not a certified statement or settlement quote. Request an official statement directly from the SACCO.</p></details>
            <details><summary>What should I do if information looks wrong?</summary><p>Contact the SACCO at {{ config('sacco.public.phone') }} or {{ config('sacco.public.email') }}. Do not share your password. Report suspected unauthorized access promptly.</p></details>
        </div>
    </section>

    <section class="public-contact" id="contact">
        <span class="public-section-kicker">LET’S TALK</span>
        <h2>We’re here for <em>your next step.</em></h2>
        <p>For membership, product terms, account support, or an official statement, contact the SACCO.</p>
        <div class="contact-details">
            <span>{{ config('sacco.public.location') }}</span>
            <span>{{ config('sacco.public.phone') }}</span>
            <span>{{ config('sacco.public.email') }}</span>
        </div>
    </section>
@endsection
