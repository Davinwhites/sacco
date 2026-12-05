<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SACCO') · {{ $activeTenant->name ?? 'SACCO' }}</title>
    <link rel="stylesheet" href="{{ asset('app.css') }}">
    @include('partials.pwa-head')
    @stack('head')
</head>
@php($showAdminSidebar = auth()->check() && ! in_array(auth()->user()->role, ['member', 'platform_admin'], true))
@php($isMemberPortal = auth()->check() && auth()->user()->role === 'member')
@php($memberPortalPageClass = $isMemberPortal ? (request()->routeIs('portal.loans') ? 'member-loans-page' : (request()->routeIs('portal.profile', 'portal.statement*', 'account.security.*') ? 'member-profile-page' : (request()->routeIs('portal.shares.*') ? 'member-shares-page' : 'member-home-page'))) : '')
<body class="{{ $showAdminSidebar ? 'admin-shell' : '' }} {{ $isMemberPortal ? 'member-shell' : '' }} {{ $memberPortalPageClass }}">
    @if ($showAdminSidebar)
        <aside class="admin-sidebar">
            <a class="sidebar-brand" href="{{ route('dashboard') }}">
                <img class="brand-logo" src="{{ asset('images/awoye-logo.jpeg') }}" alt="">
                <span>{{ $activeTenant->name ?? 'SACCO' }}<small>Management System</small></span>
            </a>
            <button class="admin-menu-toggle" type="button" aria-label="Open admin menu" aria-expanded="false" aria-controls="admin-navigation">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
            <nav class="sidebar-nav" id="admin-navigation" aria-label="Admin navigation">

                {{-- Dashboard --}}
                <a class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">
                    <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                    Dashboard
                </a>

                {{-- Clients --}}
                @canany(['members.view', 'members.create'])
                <div class="sidebar-group {{ request()->routeIs('members.*', 'support-tickets.*') ? 'open' : '' }}">
                    <button type="button" class="sidebar-group-toggle">
                        <svg class="sidebar-icon" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        Clients
                        <svg class="sidebar-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="sidebar-group-items">
                        @can('members.view')<a class="sidebar-link {{ request()->routeIs('members.index', 'members.show') ? 'active' : '' }}" href="{{ route('members.index') }}">Clients</a>@endcan
                        @can('members.create')<a class="sidebar-link {{ request()->routeIs('members.create') ? 'active' : '' }}" href="{{ route('members.create') }}">Add Client</a>@endcan
                        @can('members.view')<a class="sidebar-link {{ request()->routeIs('support-tickets.*') ? 'active' : '' }}" href="{{ route('support-tickets.index') }}">Support Requests</a>@endcan
                    </div>
                </div>
                @endcanany

                {{-- Accounts --}}
                @canany(['savings.view', 'loans.applications.view', 'loans.products.manage', 'fees.view', 'shares.manage', 'shares.purchase.post'])
                <div class="sidebar-group {{ request()->routeIs('savings.*', 'loan-applications.*', 'loan-products.*', 'processing-fees.*') ? 'open' : '' }}">
                    <button type="button" class="sidebar-group-toggle">
                        <svg class="sidebar-icon" viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                        Accounts
                        <svg class="sidebar-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="sidebar-group-items">
                        @can('savings.view')<a class="sidebar-link {{ request()->routeIs('savings.*') ? 'active' : '' }}" href="{{ route('savings.index') }}">Savings Accounts</a>@endcan
                        @can('loans.applications.view')<a class="sidebar-link {{ request()->routeIs('loan-applications.*') ? 'active' : '' }}" href="{{ route('loan-applications.index') }}">{{ auth()->user()->role === 'credit_approver' ? 'Disbursement Approvals' : 'Loan Applications' }}</a>@endcan
                        @can('loans.products.manage')<a class="sidebar-link {{ request()->routeIs('loan-products.*') ? 'active' : '' }}" href="{{ route('loan-products.index') }}">Loan Products</a>@endcan
                        @can('fees.view')<a class="sidebar-link {{ request()->routeIs('processing-fees.*') ? 'active' : '' }}" href="{{ route('processing-fees.index') }}">Loan Fees</a>@endcan
                        @can('shares.manage')<a class="sidebar-link {{ request()->routeIs('shares.settings') ? 'active' : '' }}" href="{{ route('shares.settings') }}">Share Settings</a>@endcan
                        @can('shares.purchase.post')<a class="sidebar-link {{ request()->routeIs('shares.purchases.*') ? 'active' : '' }}" href="{{ route('shares.purchases.index') }}">Share Purchase Requests</a>@endcan
                    </div>
                </div>
                @endcanany

                {{-- Transactions --}}
                @canany(['savings.view', 'loans.repay', 'savings.withdraw.approve', 'expenses.manage'])
                <div class="sidebar-group {{ request()->routeIs('deposits.*', 'loan-repayments.*', 'withdrawals.*', 'expenses.*') ? 'open' : '' }}">
                    <button type="button" class="sidebar-group-toggle">
                        <svg class="sidebar-icon" viewBox="0 0 24 24"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg>
                        Transactions
                        <svg class="sidebar-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="sidebar-group-items">
                        @can('savings.view')<a class="sidebar-link {{ request()->routeIs('deposits.*') ? 'active' : '' }}" href="{{ route('deposits.index') }}">Client Deposits</a>@endcan
                        @can('loans.repay')<a class="sidebar-link {{ request()->routeIs('loan-repayments.*') ? 'active' : '' }}" href="{{ route('loan-repayments.index') }}">Loan Repayments</a>@endcan
                        @can('savings.withdraw.approve')<a class="sidebar-link {{ request()->routeIs('withdrawals.*') ? 'active' : '' }}" href="{{ route('withdrawals.index') }}">Withdrawal Approvals @if(($pendingApprovals ?? 0) > 0)<em class="sidebar-badge">{{ $pendingApprovals ?? '' }}</em>@endif</a>@endcan
                        @can('expenses.manage')<a class="sidebar-link {{ request()->routeIs('expenses.*') ? 'active' : '' }}" href="{{ route('expenses.index') }}">Operating Expenses</a>@endcan
                    </div>
                </div>
                @endcanany

                {{-- Reports --}}
                @canany(['reports.view', 'audit.view'])
                <div class="sidebar-group {{ request()->routeIs('reports.*', 'audit.*') ? 'open' : '' }}">
                    <button type="button" class="sidebar-group-toggle">
                        <svg class="sidebar-icon" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                        Reports
                        <svg class="sidebar-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="sidebar-group-items">
                        @can('reports.view')<a class="sidebar-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}">Reports</a>@endcan
                        @can('audit.view')<a class="sidebar-link {{ request()->routeIs('audit.*') ? 'active' : '' }}" href="{{ route('audit.index') }}">Audit Trail</a>@endcan
                    </div>
                </div>
                @endcanany

                {{-- System --}}
                @canany(['users.manage', 'settings.manage'])
                <div class="sidebar-group {{ request()->routeIs('staff.*', 'settings.*') ? 'open' : '' }}">
                    <button type="button" class="sidebar-group-toggle">
                        <svg class="sidebar-icon" viewBox="0 0 24 24"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
                        System
                        <svg class="sidebar-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="sidebar-group-items">
                        @can('users.manage')<a class="sidebar-link {{ request()->routeIs('staff.*') ? 'active' : '' }}" href="{{ route('staff.index') }}">Staff & Roles</a>@endcan
                        @can('settings.manage')<a class="sidebar-link" href="{{ route('settings.member-fields.index') }}">Settings</a>@endcan
                    </div>
                </div>
                @endcanany

                <a class="sidebar-link sidebar-logout" href="{{ route('account.security.edit') }}">
                    <svg class="sidebar-icon" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    Security
                </a>
            </nav>
            <div class="sidebar-footer">
                <strong>{{ $activeTenant->name ?? 'SACCO' }}</strong>
                <small>&copy; {{ date('Y') }}. All rights reserved.</small>
            </div>
        </aside>
    @endif
    <header class="topbar {{ $isMemberPortal ? 'member-topbar' : '' }}">
        <a class="brand" href="{{ route('dashboard') }}">
            <img class="brand-logo" src="{{ asset('images/awoye-logo.jpeg') }}" alt="">
            <span>{{ $activeTenant->name ?? 'SACCO' }} <small>{{ $isMemberPortal ? 'Member portal' : 'management' }}</small></span>
        </a>
        @auth
            <nav class="nav-links" aria-label="Main navigation">
                @if (auth()->user()->role === 'platform_admin')<a href="{{ route('platform.tenants.index') }}">Organizations</a>@endif
                @if ($isMemberPortal)
                    <a href="{{ route('portal.loans') }}">Loans</a>
                    <a href="{{ route('portal.profile') }}">Account</a>
                @else
                    @can('own.statement.view')<a href="{{ route('portal.home') }}">My account</a>@endcan
                @endif
            </nav>
            <div class="user-menu">
                <span>{{ auth()->user()->name }} <small>{{ str_replace('_', ' ', auth()->user()->role ?? 'no role') }}</small></span>
                <a class="text-link" href="{{ route('account.security.edit') }}">Security</a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="button button-quiet" type="submit">Sign out</button></form>
            </div>
        @endauth
    </header>
    <main class="page">
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if (session('mail_notice'))
            <div class="notice-card" role="status"><strong>Email delivery is not configured</strong><p>{{ session('mail_notice') }}</p></div>
        @endif
        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <strong>Please review the following:</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
    @if ($isMemberPortal)
        <nav class="member-bottom-nav" aria-label="Member navigation">
            <a href="{{ route('portal.home') }}" class="{{ request()->routeIs('portal.home', 'portal.shares.*') ? 'active' : '' }}">
                <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Home
            </a>
            <a href="{{ route('portal.loans') }}" class="{{ request()->routeIs('portal.loans') ? 'active' : '' }}">
                <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="1"/><path d="M8 8h8M8 12h8M8 16h5"/></svg>Loans
            </a>
            <a href="{{ route('portal.profile') }}" class="{{ request()->routeIs('portal.profile', 'portal.statement*', 'account.security.*') ? 'active' : '' }}">
                <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>Account
            </a>
        </nav>
    @endif
    <footer class="footer">Internal financial records · Access is logged · Verify entries against approved procedures.</footer>
    @if ($showAdminSidebar)
    <script>
    var adminMenuToggle = document.querySelector('.admin-menu-toggle');
    if (adminMenuToggle) {
        adminMenuToggle.addEventListener('click', function() {
            var expanded = this.getAttribute('aria-expanded') === 'true';
            this.closest('.admin-sidebar').classList.toggle('menu-open', !expanded);
            this.setAttribute('aria-expanded', String(!expanded));
            this.setAttribute('aria-label', expanded ? 'Open admin menu' : 'Close admin menu');
        });
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && adminMenuToggle.getAttribute('aria-expanded') === 'true') {
                adminMenuToggle.click();
                adminMenuToggle.focus();
            }
        });
    }
    document.querySelectorAll('.sidebar-group-toggle').forEach(function(btn) {
        btn.addEventListener('click', function() {
            this.closest('.sidebar-group').classList.toggle('open');
        });
    });
    </script>
    @endif
    @stack('scripts')
</body>
</html>
