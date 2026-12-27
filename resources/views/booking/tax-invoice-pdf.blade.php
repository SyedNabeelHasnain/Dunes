<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tax Invoice {{ $invoice->invoice_number }} - #{{ $booking->reference }}</title>
    <style>
        @page {
            margin: 22px 26px;
            size: a4 portrait;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #0f172a;
            margin: 0;
            padding: 0;
            font-size: 11px;
            line-height: 1.45;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .brand-title {
            font-size: 18px;
            font-weight: bold;
            color: #0f172a;
            letter-spacing: 0.4px;
            margin: 0;
        }
        .brand-sub {
            font-size: 10px;
            color: #d97706;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-top: 2px;
        }
        .trn-pill {
            display: inline-block;
            margin-top: 5px;
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 3px 8px;
            font-size: 10px;
            font-weight: bold;
            color: #0f172a;
            font-family: 'Courier New', Courier, monospace;
        }
        .invoice-badge {
            background-color: #0f172a;
            color: #ffffff;
            border-radius: 6px;
            padding: 10px 14px;
            text-align: right;
        }
        .invoice-title {
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #fbbf24;
        }
        .invoice-no {
            font-size: 13px;
            font-weight: bold;
            font-family: 'Courier New', Courier, monospace;
            margin-top: 3px;
            color: #ffffff;
        }
        .invoice-meta {
            font-size: 9px;
            color: #cbd5e1;
            margin-top: 3px;
        }
        .two-col {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .info-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px 12px;
            vertical-align: top;
        }
        .box-heading {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            color: #64748b;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        .info-line {
            margin: 2px 0;
            font-size: 10.5px;
            color: #1e293b;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .items-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 9.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 7px 8px;
            text-align: left;
            border: 1px solid #0f172a;
        }
        .items-table td {
            padding: 7px 8px;
            border: 1px solid #e2e8f0;
            vertical-align: top;
            font-size: 10.5px;
        }
        .items-table tr:nth-child(even) td {
            background-color: #f8fafc;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .mono {
            font-family: 'Courier New', Courier, monospace;
        }
        .summary-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
        }
        .totals-table td {
            padding: 6px 10px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 10.5px;
        }
        .totals-label {
            color: #475569;
            font-weight: bold;
        }
        .totals-val {
            text-align: right;
            font-weight: bold;
            color: #0f172a;
            font-family: 'Courier New', Courier, monospace;
        }
        .grand-row td {
            background-color: #0f172a;
            color: #ffffff;
            font-size: 12px;
            font-weight: bold;
            border-bottom: none;
            padding: 8px 10px;
        }
        .settled-pill {
            display: inline-block;
            background-color: #dcfce7;
            color: #166534;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .due-pill {
            display: inline-block;
            background-color: #fef3c7;
            color: #92400e;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .qr-card {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 10px;
            text-align: center;
        }
        .compliance-note {
            background-color: #fffbeb;
            border-left: 3px solid #d97706;
            padding: 8px 12px;
            font-size: 9.5px;
            color: #78350f;
            margin-bottom: 14px;
        }
        .footer-table {
            width: 100%;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            font-size: 9px;
            color: #64748b;
        }
    </style>
</head>
<body>
@php
    $currency = $invoice->currency ?: 'AED';
    $issuedDateDisplay = $invoice->issued_at
        ? $invoice->issued_at->timezone('Asia/Dubai')->format('d M Y, H:i') . ' GST'
        : now('Asia/Dubai')->format('d M Y, H:i') . ' GST';

    $tourDateDisplay = 'Confirmed Date';
    if (!empty($booking->tour_date)) {
        try {
            $tourDateDisplay = ($booking->tour_date instanceof \DateTimeInterface)
                ? $booking->tour_date->format('d M Y')
                : \Carbon\Carbon::parse($booking->tour_date)->format('d M Y');
        } catch (\Throwable) {
            $tourDateDisplay = (string) $booking->tour_date;
        }
    }

    $adults = max(0, (int) ($booking->adults ?? 1));
    $children = max(0, (int) ($booking->children ?? 0));
    $infants = max(0, (int) ($booking->infants ?? 0));

    $packageGross = round((float) ($booking->subtotal ?? 0), 2);
    $addonsGross = round((float) ($booking->addons_total ?? 0), 2);
    $discountGross = round((float) ($booking->discount_amount ?? 0), 2);

    // If subtotal was zero on legacy rows, treat invoice gross total as package gross
    if ($packageGross <= 0 && $addonsGross <= 0) {
        $packageGross = round((float) $invoice->gross_total, 2);
    }

    $packageNet = round($packageGross / 1.05, 2);
    $packageVat = round($packageGross - $packageNet, 2);
@endphp

    <!-- Top Header -->
    <table class="header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td style="width: 58%; vertical-align: top;">
                <div class="brand-title">{{ strtoupper($companyMeta['legal_name'] ?? 'DUNES DISCOVERY TOURISM LLC') }}</div>
                <div class="brand-sub">Licensed Tourism Operator &bull; Dubai, United Arab Emirates</div>
                <div class="trn-pill">TRN: {{ $companyMeta['trn_number'] ?? $invoice->trn_number }}</div>
                <div style="font-size: 9.5px; color: #475569; margin-top: 4px;">
                    DET Tourism License #{{ $companyMeta['license_number'] ?? '1430583' }} &bull; {{ $companyMeta['address'] ?? 'Dubai, UAE' }}<br>
                    Tel: {{ $companyMeta['phone'] ?? '+971 50 245 6056' }} &bull; Email: {{ $companyMeta['email'] ?? 'info@dunesdiscoverytourism.com' }}
                </div>
            </td>
            <td style="width: 42%; vertical-align: top;">
                <div class="invoice-badge">
                    <div class="invoice-title">TAX INVOICE</div>
                    <div class="invoice-no">{{ $invoice->invoice_number }}</div>
                    <div class="invoice-meta">
                        Issued: {{ $issuedDateDisplay }}<br>
                        Booking Ref: #{{ $booking->reference }}
                    </div>
                </div>
            </td>
        </tr>
    </table>

    <!-- Bill To & Supply Metadata -->
    <table class="two-col" cellpadding="0" cellspacing="0">
        <tr>
            <td style="width: 52%; padding-right: 10px; vertical-align: top;">
                <div class="info-box">
                    <div class="box-heading">Bill To (Recipient Details)</div>
                    <div class="info-line"><strong>{{ $invoice->customer_name ?: ($booking->name ?: 'Valued Guest') }}</strong></div>
                    @if(!empty($invoice->customer_email))
                        <div class="info-line">Email: {{ $invoice->customer_email }}</div>
                    @endif
                    @if(!empty($invoice->customer_phone))
                        <div class="info-line">Phone: {{ $invoice->customer_phone }}</div>
                    @endif
                    @if(!empty($booking->pickup_location))
                        <div class="info-line">Location: {{ $booking->pickup_location }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 48%; padding-left: 10px; vertical-align: top;">
                <div class="info-box">
                    <div class="box-heading">Supply &amp; Tax Particulars</div>
                    <div class="info-line"><strong>Date of Supply:</strong> {{ $tourDateDisplay }}</div>
                    <div class="info-line"><strong>Currency:</strong> {{ $currency }} (UAE Dirham)</div>
                    <div class="info-line"><strong>VAT Treatment:</strong> Standard Rate ({{ number_format((float) $invoice->vat_rate, 2) }}% Inclusive)</div>
                    <div class="info-line">
                        <strong>Payment Status:</strong>
                        @if((float) $invoice->balance_due <= 0.001)
                            <span class="settled-pill">Paid in Full</span>
                        @else
                            <span class="due-pill">{{ ucfirst((string) ($booking->payment_status ?: 'Unpaid')) }} ({{ ucfirst((string) ($booking->payment_method ?: 'Cash')) }})</span>
                        @endif
                    </div>
                </div>
            </td>
        </tr>
    </table>

    <!-- Line Items Table -->
    <table class="items-table" cellpadding="0" cellspacing="0">
        <thead>
            <tr>
                <th style="width: 44%;">Description of Services</th>
                <th class="text-center" style="width: 10%;">Qty</th>
                <th class="text-right" style="width: 15%;">Net Ex-VAT ({{ $currency }})</th>
                <th class="text-right" style="width: 14%;">VAT 5% ({{ $currency }})</th>
                <th class="text-right" style="width: 17%;">Gross Total ({{ $currency }})</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>{{ $booking->tour_name ?: ($booking->tour?->name ?? 'Dubai Tourism Experience') }}</strong><br>
                    <span style="color: #475569; font-size: 9.5px;">
                        Package: {{ $booking->tier_name ?: ($booking->tier?->display_name ?: 'Standard Package') }}<br>
                        Party: {{ $adults }} Adult(s)@if($children > 0), {{ $children }} Child(ren)@endif @if($infants > 0), {{ $infants }} Infant(s)@endif &bull; Tour Date: {{ $tourDateDisplay }}
                    </span>
                </td>
                <td class="text-center">{{ max(1, $adults + $children) }}</td>
                <td class="text-right mono">{{ number_format($packageNet, 2) }}</td>
                <td class="text-right mono">{{ number_format($packageVat, 2) }}</td>
                <td class="text-right mono"><strong>{{ number_format($packageGross, 2) }}</strong></td>
            </tr>

            @if($booking->addons && $booking->addons->count() > 0)
                @foreach($booking->addons as $addon)
                    @php
                        $addonQty = max(1, (int) ($addon->quantity ?? 1));
                        $addonLineGross = round((float) $addon->price * $addonQty, 2);
                        $addonLineNet = round($addonLineGross / 1.05, 2);
                        $addonLineVat = round($addonLineGross - $addonLineNet, 2);
                    @endphp
                    <tr>
                        <td>
                            <strong>Add-on: {{ $addon->addon_name }}</strong><br>
                            <span style="color: #64748b; font-size: 9px;">Unit rate: {{ $currency }} {{ number_format((float) $addon->price, 2) }} (Incl. 5% VAT)</span>
                        </td>
                        <td class="text-center">{{ $addonQty }}</td>
                        <td class="text-right mono">{{ number_format($addonLineNet, 2) }}</td>
                        <td class="text-right mono">{{ number_format($addonLineVat, 2) }}</td>
                        <td class="text-right mono">{{ number_format($addonLineGross, 2) }}</td>
                    </tr>
                @endforeach
            @elseif($addonsGross > 0)
                @php
                    $addonsNet = round($addonsGross / 1.05, 2);
                    $addonsVat = round($addonsGross - $addonsNet, 2);
                @endphp
                <tr>
                    <td><strong>Optional Tour Add-ons &amp; Upgrades</strong></td>
                    <td class="text-center">1</td>
                    <td class="text-right mono">{{ number_format($addonsNet, 2) }}</td>
                    <td class="text-right mono">{{ number_format($addonsVat, 2) }}</td>
                    <td class="text-right mono">{{ number_format($addonsGross, 2) }}</td>
                </tr>
            @endif

            @if($discountGross > 0)
                @php
                    $discountNet = round($discountGross / 1.05, 2);
                    $discountVat = round($discountGross - $discountNet, 2);
                @endphp
                <tr>
                    <td style="color: #15803d;">
                        <strong>Discount Applied{{ !empty($booking->coupon_code) ? ' (Promo: '.$booking->coupon_code.')' : '' }}</strong>
                    </td>
                    <td class="text-center">1</td>
                    <td class="text-right mono" style="color: #15803d;">-{{ number_format($discountNet, 2) }}</td>
                    <td class="text-right mono" style="color: #15803d;">-{{ number_format($discountVat, 2) }}</td>
                    <td class="text-right mono" style="color: #15803d;">-{{ number_format($discountGross, 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <!-- QR Verification & Tax Summary -->
    <table class="summary-wrap" cellpadding="0" cellspacing="0">
        <tr>
            <td style="width: 36%; padding-right: 12px; vertical-align: top;">
                <div class="qr-card">
                    <div style="font-size: 9px; font-weight: bold; text-transform: uppercase; color: #475569; margin-bottom: 6px;">
                        Digital Verification QR
                    </div>
                    @if(!empty($qrCodeUrl))
                        <img src="{{ $qrCodeUrl }}" width="96" height="96" style="display: block; margin: 0 auto;" alt="Tax Invoice QR">
                    @elseif(!empty($qrSvg))
                        <div style="width: 96px; height: 96px; margin: 0 auto;">{!! $qrSvg !!}</div>
                    @else
                        <div style="padding: 20px 6px; border: 1px dashed #cbd5e1; font-size: 9px; color: #64748b;">
                            {{ $invoice->invoice_number }}
                        </div>
                    @endif
                    <div style="font-size: 8.5px; color: #64748b; margin-top: 6px;">
                        Invoice: {{ $invoice->invoice_number }}<br>
                        Ref: #{{ $booking->reference }}
                    </div>
                </div>
            </td>
            <td style="width: 64%; vertical-align: top;">
                <table class="totals-table" cellpadding="0" cellspacing="0">
                    <tr>
                        <td class="totals-label">Taxable Supply Amount (Excl. 5% VAT)</td>
                        <td class="totals-val">{{ $currency }} {{ number_format((float) $invoice->net_taxable_amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td class="totals-label">UAE Standard VAT @ {{ number_format((float) $invoice->vat_rate, 2) }}%</td>
                        <td class="totals-val">{{ $currency }} {{ number_format((float) $invoice->vat_amount, 2) }}</td>
                    </tr>
                    <tr class="grand-row">
                        <td>Gross Invoice Total (Incl. 5% VAT)</td>
                        <td class="text-right mono">{{ $currency }} {{ number_format((float) $invoice->gross_total, 2) }}</td>
                    </tr>
                    <tr>
                        <td class="totals-label" style="color: #15803d;">Amount Paid / Received</td>
                        <td class="totals-val" style="color: #15803d;">{{ $currency }} {{ number_format((float) $invoice->paid_amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td class="totals-label">Balance Due</td>
                        <td class="totals-val" style="color: {{ (float) $invoice->balance_due > 0.001 ? '#b91c1c' : '#15803d' }};">
                            @if((float) $invoice->balance_due <= 0.001)
                                {{ $currency }} 0.00 (SETTLED)
                            @else
                                {{ $currency }} {{ number_format((float) $invoice->balance_due, 2) }}
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- UAE FTA Compliance Statement -->
    <div class="compliance-note">
        <strong>UAE VAT COMPLIANCE NOTICE:</strong> This is a computer-generated Tax Invoice issued in accordance with UAE Federal Decree-Law No. (8) of 2017 on Value Added Tax and Executive Regulations. All listed tourism service prices are inclusive of 5% UAE VAT. No physical signature is required for validity.
    </div>

    <!-- Footer -->
    <table class="footer-table" cellpadding="0" cellspacing="0">
        <tr>
            <td style="width: 60%; vertical-align: top;">
                <strong>{{ strtoupper($companyMeta['legal_name'] ?? 'DUNES DISCOVERY TOURISM LLC') }}</strong><br>
                TRN: {{ $companyMeta['trn_number'] ?? $invoice->trn_number }} &bull; DET License #{{ $companyMeta['license_number'] ?? '1430583' }}
            </td>
            <td style="width: 40%; text-align: right; vertical-align: top;">
                Accounts &amp; Concierge Support<br>
                {{ $companyMeta['email'] ?? 'info@dunesdiscoverytourism.com' }} &bull; {{ $companyMeta['phone'] ?? '+971 50 245 6056' }}
            </td>
        </tr>
    </table>
</body>
</html>
