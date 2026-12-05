@extends('layouts.app')

@section('title', 'Loan estimate')

@section('content')
    <div class="page-heading">
        <div><span class="eyebrow">INDICATIVE QUOTE</span><h1>{{ $product->product_name }}</h1><p class="muted">Request {{ $form['amount'] }} {{ $activeTenant->currency }} by {{ \Illuminate\Support\Carbon::parse($form['due_date'])->format('d M Y') }}.</p></div>
        <a class="text-link" href="{{ route('portal.home') }}">← Back to My account</a>
    </div>
    <section class="stat-grid">
        <article class="stat-card"><span>Estimated interest</span><strong>{{ \App\Domain\Support\Money::format($quote['interest']) }} {{ $activeTenant->currency }}</strong><small>{{ $product->annual_rate_percent }}% annual · {{ str($product->interest_method)->title() }}</small></article>
        <article class="stat-card"><span>Estimated total repayment</span><strong>{{ \App\Domain\Support\Money::format($quote['total']) }} {{ $activeTenant->currency }}</strong><small>{{ $quote['instalments'] }} {{ $quote['frequency'] }} instalments</small></article>
    </section>
    <section class="panel">
        <div class="panel-heading"><div><span class="eyebrow">{{ str($quote['frequency'])->upper() }} PLAN</span><h2>Estimated repayment schedule</h2></div></div>
        <div class="table-wrap"><table><thead><tr><th>Instalment</th><th>Due date</th><th>Principal</th><th>Interest</th><th>Total</th><th>Balance</th></tr></thead><tbody>
            @foreach ($quote['schedule'] as $row)
                <tr><td>{{ $row['no'] }}</td><td>{{ \Illuminate\Support\Carbon::parse($row['due_date'])->format('d M Y') }}</td><td>{{ $row['principal'] }} {{ $activeTenant->currency }}</td><td>{{ $row['interest'] }} {{ $activeTenant->currency }}</td><td>{{ $row['total'] }} {{ $activeTenant->currency }}</td><td>{{ $row['balance'] }} {{ $activeTenant->currency }}</td></tr>
            @endforeach
        </tbody></table></div>
        <div class="notice-card"><strong>This is an estimate, not loan approval.</strong><p>It uses the current product terms and the payoff date configured by the SACCO. The SACCO may revise the final schedule based on the actual approval and disbursement date, and an approved request does not guarantee disbursement.</p></div>
        <form method="post" action="{{ route('portal.loan.store') }}" class="form-actions">
            @csrf
            <input type="hidden" name="product_id" value="{{ $form['product_id'] }}">
            <input type="hidden" name="amount" value="{{ $form['amount'] }}">
            <input type="hidden" name="due_date" value="{{ $form['due_date'] }}">
            <input type="hidden" name="reason" value="{{ $form['reason'] }}">
            <button class="button button-primary" type="submit">Submit loan request for review</button>
            <a class="button button-quiet" href="{{ route('portal.home') }}">Cancel</a>
        </form>
    </section>
@endsection
