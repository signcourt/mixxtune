<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $cash ? 'ADVANCE PAYMENT VOUCHER' : 'RECOVERABLE EXPENSE NOTE' }} - {{ $number }}</title>
    <style>
        @page { margin: 32px; }
        body { font-family: DejaVu Sans, sans-serif; color:#172033; font-size:11px; line-height:1.55; }
        .header { border-bottom:3px solid #7c3aed; padding-bottom:16px; margin-bottom:20px; }
        table { width:100%; border-collapse:collapse; }
        .fromname { font-size:20px; font-weight:bold; color:#111827; }
        .title { text-align:right; font-size:18px; font-weight:bold; color:#5b21b6; }
        .number { text-align:right; margin-top:5px; color:#64748b; }
        .box td { vertical-align:top; padding:12px; border:1px solid #e2e8f0; }
        .label { color:#64748b; font-size:9px; text-transform:uppercase; margin-bottom:5px; letter-spacing:.6px; }
        .section-title { margin-top:20px; margin-bottom:8px; font-size:10px; font-weight:bold; text-transform:uppercase; color:#475569; letter-spacing:.6px; }
        .items th,.items td { padding:10px; border:1px solid #e2e8f0; }
        .items th { background:#f1f5f9; text-align:left; color:#475569; }
        .right { text-align:right; white-space:nowrap; }
        .total td { border-top:2px solid #7c3aed; border-bottom:2px solid #7c3aed; font-size:14px; font-weight:bold; padding:10px; }
        .sign td { padding-top:54px; width:50%; color:#475569; }
        .footer { margin-top:26px; border-top:1px solid #e2e8f0; padding-top:10px; color:#94a3b8; font-size:9px; text-align:center; }
    </style>
</head>
<body>
<div class="header">
    <table><tr>
        <td><div class="fromname">{{ $companyName }}</div></td>
        <td>
            <div class="title">{{ $cash ? 'ADVANCE PAYMENT VOUCHER' : 'RECOVERABLE EXPENSE NOTE' }}</div>
            <div class="number">{{ $number }}</div>
        </td>
    </tr></table>
</div>
<table class="box"><tr>
    <td style="width:50%;">
        <div class="label">{{ $cash ? 'Paid by' : 'Spent by' }}</div>
        <strong>{{ $companyName }}</strong><br>
        @if($companyAddress){{ $companyAddress }}<br>@endif
        @if($companyGstin)GSTIN: {{ $companyGstin }}@endif
    </td>
    <td style="width:50%;">
        <div class="label">{{ $cash ? 'Paid to' : 'On behalf of' }}</div>
        <strong>{{ $ownerName }}</strong><br>
        @if($ownerAddress){{ $ownerAddress }}<br>@endif
        @if($ownerGstin)GSTIN: {{ $ownerGstin }}@endif
    </td>
</tr></table>
<table class="box" style="margin-top:12px;"><tr>
    <td><div class="label">{{ $cash ? 'Paid on' : 'Date' }}</div>{{ $paidOn }}</td>
    <td><div class="label">Advance plan</div>{{ $plan->plan_number ?: '#'.$plan->id }}</td>
    <td><div class="label">Payment reference</div>{{ $expense->reference_number ?: '—' }}</td>
</tr></table>
<div class="section-title">Details</div>
<table class="items">
    <thead><tr><th>Description</th><th class="right">Amount (INR)</th></tr></thead>
    <tbody><tr>
        <td>
            <strong>{{ $what }}</strong>@if($expense->title && strcasecmp($expense->title, $what) !== 0 && strcasecmp($expense->title, 'Initial Advance') !== 0) – {{ $expense->title }}@endif
            <br>{{ $plan->title }}
            @if($details)<br>{{ $details }}@endif
        </td>
        <td class="right">{{ number_format((float) $expense->amount, 2) }}</td>
    </tr></tbody>
</table>
<table style="width:52%; margin-left:auto; margin-top:16px;">
    <tr class="total"><td>{{ $cash ? 'Advance paid' : 'Amount to be recovered' }}</td><td class="right">INR {{ number_format((float) $expense->amount, 2) }}</td></tr>
</table>
<div class="section-title">How it is recovered</div>
<table class="box"><tr>
    <td><div class="label">From each royalty</div>{{ $recoveryPct }}% of the revenue is used for repayment until it is fully recovered</td>
    <td><div class="label">Total on this plan</div>INR {{ number_format((float) $plan->total_recoverable_amount, 2) }}</td>
    <td><div class="label">Still to recover today</div>INR {{ number_format((float) $plan->outstanding_amount, 2) }}</td>
</tr></table>
@if($note)
    <div class="section-title">Note</div>
    <div>{{ $note }}</div>
@endif
<table class="sign"><tr>
    <td>For {{ $companyName }}<br>Authorised signatory</td>
    <td style="text-align:right;">Received / acknowledged by<br>{{ $ownerName }}</td>
</tr></table>
<div class="footer">
    {{ $cash ? 'This voucher records an advance paid against future royalties.' : 'This note records an amount spent for the owner that is recovered from future royalties.' }}
    It is not a tax invoice. Each recovery is shown on the owner's royalty bill for that month.
</div>
</body>
</html>
