@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="page-heading">
        <div>
            <span class="eyebrow">EXECUTIVE DASHBOARD</span>
            <h1>Good day, {{ auth()->user()->name }}</h1>
            <p class="muted">Real-time overview of your SACCO's financial health and operations.</p>
        </div>
        <span class="as-of">Data as of {{ $asOf->format('d M Y, H:i') }}</span>
    </div>

    @if ($summary)
        {{-- ═══ PRIMARY KPI CARDS ═══ --}}
        <section class="kpi-grid">
            <article class="kpi-card kpi-members">
                <div class="kpi-icon kpi-icon-blue"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
                <div class="kpi-body">
                    <span class="kpi-label">Active Clients</span>
                    <strong class="kpi-value">{{ number_format($summary['members']) }}</strong>
                    <small class="kpi-sub">{{ number_format($summary['savings_accounts']) }} savings accounts</small>
                </div>
            </article>

            <article class="kpi-card kpi-savings">
                <div class="kpi-icon kpi-icon-green"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
                <div class="kpi-body">
                    <span class="kpi-label">Total Savings Portfolio</span>
                    <strong class="kpi-value">{{ $currency }} {{ number_format($financials['total_savings'] ?? 0) }}</strong>
                    <small class="kpi-sub">Aggregate client savings balance</small>
                </div>
            </article>

            <article class="kpi-card kpi-loans">
                <div class="kpi-icon kpi-icon-indigo"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg></div>
                <div class="kpi-body">
                    <span class="kpi-label">Outstanding Loan Portfolio</span>
                    <strong class="kpi-value">{{ $currency }} {{ number_format($financials['total_loan_outstanding'] ?? 0) }}</strong>
                    <small class="kpi-sub">{{ number_format($summary['active_loans']) }} active loans</small>
                </div>
            </article>

            <article class="kpi-card kpi-par {{ ($parData['par_percent'] ?? 0) > 5 ? 'kpi-danger' : '' }}">
                <div class="kpi-icon {{ ($parData['par_percent'] ?? 0) > 5 ? 'kpi-icon-red' : 'kpi-icon-amber' }}"><svg width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
                <div class="kpi-body">
                    <span class="kpi-label">Portfolio at Risk</span>
                    <strong class="kpi-value">{{ number_format($parData['par_percent'] ?? 0, 2) }}%</strong>
                    <small class="kpi-sub">{{ $currency }} {{ number_format($parData['total_arrears'] ?? 0) }} · {{ $parData['clients_in_arrears'] ?? 0 }} clients overdue</small>
                </div>
            </article>
        </section>

        {{-- ═══ SECONDARY METRICS ROW ═══ --}}
        <section class="metrics-row">
            <article class="metric-box">
                <span class="metric-label">Today's Deposits</span>
                <strong class="metric-value text-green">{{ $currency }} {{ number_format($todayOps['deposits'] ?? 0) }}</strong>
            </article>
            <article class="metric-box">
                <span class="metric-label">Today's Withdrawals</span>
                <strong class="metric-value text-red">{{ $currency }} {{ number_format($todayOps['withdrawals'] ?? 0) }}</strong>
            </article>
            <article class="metric-box">
                <span class="metric-label">Today's Repayments</span>
                <strong class="metric-value text-blue">{{ $currency }} {{ number_format($todayOps['repayments'] ?? 0) }}</strong>
            </article>
            <article class="metric-box">
                <span class="metric-label">Net Position Today</span>
                <strong class="metric-value {{ ($todayOps['net_inflow'] ?? 0) >= 0 ? 'text-green' : 'text-red' }}">{{ $currency }} {{ number_format($todayOps['net_inflow'] ?? 0) }}</strong>
            </article>
            <article class="metric-box metric-box-accent">
                <span class="metric-label">Share Capital</span>
                <strong class="metric-value">{{ $currency }} {{ number_format($financials['total_shares_value'] ?? 0) }}</strong>
                <small>{{ number_format($financials['total_share_units'] ?? 0) }} units</small>
            </article>
            <article class="metric-box metric-box-warn">
                <span class="metric-label">Pending Approvals</span>
                <strong class="metric-value">{{ number_format($summary['pending_approvals']) }}</strong>
                @can('loans.applications.review')<small>{{ $summary['pending_loan_applications'] }} loan requests</small>@endcan
            </article>
        </section>

        {{-- ═══ CHARTS & PAR ROW ═══ --}}
        <section class="dashboard-grid-2col">
            {{-- Savings Trend Chart --}}
            <article class="panel">
                <div class="panel-heading">
                    <div><span class="eyebrow">CASH FLOW</span><h2>Savings vs Withdrawals</h2></div>
                    <small class="muted">Last 6 months</small>
                </div>
                <div class="chart-container">
                    <canvas id="savingsTrendChart" height="260"></canvas>
                </div>
            </article>

            {{-- PAR Aging Distribution --}}
            <article class="panel">
                <div class="panel-heading">
                    <div><span class="eyebrow">RISK ANALYSIS</span><h2>Arrears Aging</h2></div>
                </div>
                @if (($parData['total_arrears'] ?? 0) > 0)
                    <div class="par-center-stat">
                        <strong>{{ number_format($parData['par_percent'], 2) }}%</strong>
                        <small>Overall PAR</small>
                    </div>
                    <div class="par-buckets">
                        <div class="par-bucket">
                            <span class="par-dot par-dot-yellow"></span>
                            <div>
                                <strong>1–30 Days</strong>
                                <span>{{ $currency }} {{ number_format($parData['buckets']['1_30']) }}</span>
                            </div>
                        </div>
                        <div class="par-bucket">
                            <span class="par-dot par-dot-orange"></span>
                            <div>
                                <strong>31–60 Days</strong>
                                <span>{{ $currency }} {{ number_format($parData['buckets']['31_60']) }}</span>
                            </div>
                        </div>
                        <div class="par-bucket">
                            <span class="par-dot par-dot-red-orange"></span>
                            <div>
                                <strong>61–90 Days</strong>
                                <span>{{ $currency }} {{ number_format($parData['buckets']['61_90']) }}</span>
                            </div>
                        </div>
                        <div class="par-bucket">
                            <span class="par-dot par-dot-red"></span>
                            <div>
                                <strong>90+ Days</strong>
                                <span>{{ $currency }} {{ number_format($parData['buckets']['90_plus']) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="par-bar">
                        @php
                            $total = max($parData['total_arrears'], 1);
                            $p1 = round(($parData['buckets']['1_30'] / $total) * 100);
                            $p2 = round(($parData['buckets']['31_60'] / $total) * 100);
                            $p3 = round(($parData['buckets']['61_90'] / $total) * 100);
                            $p4 = 100 - $p1 - $p2 - $p3;
                        @endphp
                        <div class="par-seg par-seg-yellow" style="width:{{ $p1 }}%"></div>
                        <div class="par-seg par-seg-orange" style="width:{{ $p2 }}%"></div>
                        <div class="par-seg par-seg-red-orange" style="width:{{ $p3 }}%"></div>
                        <div class="par-seg par-seg-red" style="width:{{ $p4 }}%"></div>
                    </div>
                @else
                    <div class="empty-state" style="padding:40px">
                        <span style="font-size:32px;color:#10B981">&#10003;</span>
                        <p style="margin:12px 0 0;font-size:13px;font-weight:600">No arrears detected</p>
                        <small class="muted">All loan repayments are up to date.</small>
                    </div>
                @endif
            </article>
        </section>

        {{-- ═══ QUICK ACTIONS ═══ --}}
        <section class="panel quick-actions-panel">
            <div class="panel-heading">
                <div><span class="eyebrow">SHORTCUTS</span><h2>Quick Actions</h2></div>
            </div>
            <div class="quick-actions">
                @can('members.create')<a class="qa-btn qa-btn-primary" href="{{ route('members.create') }}">+ Add Client</a>@endcan
                @can('savings.view')<a class="qa-btn" href="{{ route('deposits.index') }}">Record Deposit</a>@endcan
                @can('savings.withdraw.approve')<a class="qa-btn" href="{{ route('withdrawals.index') }}">Withdrawals</a>@endcan
                @can('loans.applications.review')<a class="qa-btn" href="{{ route('loan-applications.index') }}">Loan Requests</a>@endcan
                @can('loans.repay')<a class="qa-btn" href="{{ route('loan-repayments.index') }}">Loan Repayments</a>@endcan
                @can('reports.view')<a class="qa-btn" href="{{ route('reports.index') }}">Reports</a>@endcan
                @can('expenses.manage')<a class="qa-btn" href="{{ route('expenses.index') }}">Record Expense</a>@endcan
                @can('users.manage')<a class="qa-btn" href="{{ route('staff.index') }}">Manage Staff</a>@endcan
            </div>
        </section>

        {{-- ═══ RECENT TRANSACTIONS TABLE ═══ --}}
        @if ($recentTransactions->isNotEmpty())
        <section class="panel">
            <div class="panel-heading">
                <div><span class="eyebrow">TRANSACTIONS</span><h2>Recent Savings Activity</h2></div>
                @can('savings.view')<a class="text-link" href="{{ route('deposits.index') }}">View all →</a>@endcan
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Date & Time</th>
                            <th>Client</th>
                            <th>Type</th>
                            <th style="text-align:right">Amount ({{ $currency }})</th>
                            <th style="text-align:right">Balance After</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($recentTransactions as $txn)
                        <tr>
                            <td><span class="mono">{{ $txn->reference }}</span></td>
                            <td>{{ \Illuminate\Support\Carbon::parse($txn->created_at)->format('d M Y, H:i') }}</td>
                            <td><strong>{{ $txn->member_name }}</strong><small class="block muted">{{ $txn->member_no }}</small></td>
                            <td><span class="status {{ $txn->type === 'deposit' ? 'status-active' : 'status-suspended' }}">{{ ucfirst($txn->type) }}</span></td>
                            <td style="text-align:right;font-weight:700;font-variant-numeric:tabular-nums">{{ number_format($txn->amount) }}</td>
                            <td style="text-align:right;font-variant-numeric:tabular-nums">{{ number_format($txn->balance_after) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endif

    @else
        {{-- Limited access notice --}}
        <div class="notice-card">
            @can('users.manage')
                <strong>Your account has administrative access.</strong>
                <p>Use Staff administration to manage individual staff accounts. Financial records and posting remain unavailable to this role.</p>
            @else
                <strong>Your access is limited to your assigned role.</strong>
                <p>Use only the sections available to you. Contact an administrator if your access is incorrect.</p>
            @endcan
        </div>
    @endif

@endsection

@push('head')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
@endpush

@push('scripts')
@if ($monthlyTrends)
<script>
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('savingsTrendChart');
    if (!ctx) return;
    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: @json($monthlyTrends['labels']),
            datasets: [
                {
                    label: 'Deposits',
                    data: @json($monthlyTrends['deposits']),
                    backgroundColor: '#10B981',
                    borderRadius: 6,
                    barPercentage: 0.6,
                },
                {
                    label: 'Withdrawals',
                    data: @json($monthlyTrends['withdrawals']),
                    backgroundColor: '#F87171',
                    borderRadius: 6,
                    barPercentage: 0.6,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { font: { size: 11, weight: '600' }, padding: 16, usePointStyle: true, pointStyleWidth: 10 }
                },
                tooltip: {
                    callbacks: {
                        label: function(ctx) {
                            return ctx.dataset.label + ': {{ $currency }} ' + ctx.parsed.y.toLocaleString();
                        }
                    }
                }
            },
            scales: {
                x: { grid: { display: false }, ticks: { font: { size: 10, weight: '600' } } },
                y: {
                    beginAtZero: true,
                    grid: { color: '#E2E8F0' },
                    ticks: {
                        font: { size: 10 },
                        callback: function(v) {
                            if (v >= 1000000) return (v/1000000).toFixed(1) + 'M';
                            if (v >= 1000) return (v/1000).toFixed(0) + 'K';
                            return v;
                        }
                    }
                }
            }
        }
    });
});
</script>
@endif
@endpush
