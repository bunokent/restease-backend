<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Certificate of Full Payment</title>
    <style>
        @page {
            margin: 1in;
        }

        /*
         * Margins are reset on body instead of "*".
         * In DomPDF a "* { margin: 0 }" rule also matches the root frames and
         * overrides the @page margin, which disables the 1in page margins.
         */
        * {
            padding: 0;
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: 'DejaVu Sans', 'Segoe UI', Arial, sans-serif;
            color: #222;
            line-height: 1.55;
            font-size: 11px;
            background: #fff;
        }

        /* Header */
        .header {
            text-align: center;
            border-bottom: 2px solid #222;
            padding-bottom: 12px;
        }

        .brand {
            font-size: 22px;
            font-weight: 700;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #111;
        }

        .subtitle {
            font-size: 11px;
            color: #666;
            margin-top: 4px;
            letter-spacing: 0.3px;
        }

        /* Certificate number */
        .certificate-no {
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 10px;
            color: #555;
            text-align: center;
            letter-spacing: 0.4px;
            margin: 10px 0 22px;
        }

        /* Title */
        .certificate-title {
            font-size: 23px;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #111;
            margin-bottom: 4px;
        }

        .certificate-subtitle {
            font-size: 11px;
            text-align: center;
            color: #666;
            margin-bottom: 22px;
        }

        /* Body card */
        .certificate-body {
            border: 1px solid #cfcfcf;
            border-top: 3px solid #2b2b2b;
            border-radius: 4px;
            padding: 26px 32px 24px;
        }

        .statement {
            font-size: 11.5px;
            line-height: 1.7;
            text-align: justify;
            color: #333;
            margin-bottom: 20px;
        }

        .statement b {
            color: #111;
        }

        .statement p {
            margin: 8px 0 10px;
        }

        .statement p:last-child {
            margin-bottom: 0;
        }

        /* Summary table */
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 22px;
            font-size: 10.5px;
        }

        .details-table td {
            padding: 6px 10px;
            border-bottom: 1px solid #e8e8e8;
            vertical-align: top;
        }

        .details-table tr:last-child td {
            border-bottom: none;
        }

        .details-table td.label {
            width: 26%;
            font-weight: 600;
            color: #666;
            background: #f8f8f8;
        }

        .details-table td.value {
            width: 24%;
            color: #111;
        }

        /* Beneficiary */
        .beneficiary-row {
            font-size: 11px;
            color: #333;
            padding: 7px 14px;
            background: #f8f8f8;
            border-left: 3px solid #8b8b8b;
            border-radius: 2px;
            margin-bottom: 22px;
        }

        .beneficiary-row b {
            color: #111;
        }

        /* Signatures */
        .signature-row {
            display: table;
            width: 100%;
            margin-top: 46px;
            margin-bottom: 12px;
        }

        .signature-col {
            display: table-cell;
            width: 50%;
            text-align: center;
            padding: 0 28px;
        }

        .signature-col:first-child {
            padding-left: 0;
        }

        .signature-col:last-child {
            padding-right: 0;
        }

        .signature-line {
            border-top: 1px solid #444;
            padding-top: 6px;
            font-size: 10px;
            font-weight: 600;
            color: #444;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .signature-name {
            font-size: 10.5px;
            font-weight: 700;
            color: #111;
            margin-top: 3px;
        }

        /* Stamp */
        .stamp {
            border: 1px dashed #c0c0c0;
            padding: 8px 12px;
            font-size: 9px;
            color: #777;
            text-align: center;
            letter-spacing: 0.4px;
            border-radius: 2px;
            margin-top: 12px;
        }

        /* Footer */
        .footer {
            margin-top: 18px;
            border-top: 1px solid #ccc;
            padding-top: 12px;
            font-size: 9px;
            color: #888;
            text-align: center;
            letter-spacing: 0.2px;
        }
    </style>
</head>
<body>

<!-- Header -->
<div class="header">
    <div class="brand">Restease Funeral Plans</div>
    <div class="subtitle">Certification of Completed Package Payment</div>
</div>

<!-- Certificate number -->
<div class="certificate-no">Certificate No: {{ $certificate_no }}</div>

<!-- Title -->
<div class="certificate-title">Certificate of Full Payment</div>
<div class="certificate-subtitle">
    This is to certify that the funeral service package below has been fully paid.
</div>

<!-- Body -->
<div class="certificate-body">
    <div class="statement">
        <b>To Whom It May Concern:</b>
        <p>
            This certifies that <b>{{ $client_full_name }}</b>, holder of package no. <b>{{ $package_no }}</b>,
            has fully paid the <b>{{ $package_name }}</b> in the total amount of <b>₱{{ number_format((float) $detail->total_amount, 2) }}</b>
            ({{ $amount_in_words }}).
        </p>
        <p>
            All scheduled installments have been settled as of {{ $generated_at->format('F d, Y') }}.
            The package is now in <b>Ready for Use</b> status and the plan holder is entitled to avail
            of the services covered by this package.
        </p>
    </div>

    <table class="details-table">
        <tr>
            <td class="label">Package</td>
            <td class="value" colspan="3">{{ $package_name }}</td>
        </tr>
        <tr>
            <td class="label">Package Number</td>
            <td class="value">{{ $package_no }}</td>
            <td class="label">Payment Frequency</td>
            <td class="value">{{ ucfirst(str_replace('_', ' ', $detail->payment_frequency)) }}</td>
        </tr>
        <tr>
            <td class="label">Total Amount</td>
            <td class="value">₱{{ number_format((float) $detail->total_amount, 2) }}</td>
            <td class="label">Total Paid</td>
            <td class="value">₱{{ number_format($total_paid, 2) }}</td>
        </tr>
    </table>

    @if($beneficiary)
        <div class="beneficiary-row">
            <b>Beneficiary:</b> {{ $beneficiary->name }} ({{ $beneficiary->beneficiary_relationship }})
        </div>
    @endif

    <!-- Signatures -->
    <div class="signature-row">
        <div class="signature-col">
            <div class="signature-line">Authorized Signature</div>
            <div class="signature-name">Restease Funeral Plans</div>
        </div>
        <div class="signature-col">
            <div class="signature-line">Plan Holder</div>
            <div class="signature-name">{{ $client_full_name }}</div>
        </div>
    </div>

    <!-- Stamp -->
    <div class="stamp">
        GENERATED ON {{ $generated_at->format('M d, Y H:i') }} | REMAINS VALID FOR SERVICE REDEMPTION
    </div>
</div>

<!-- Footer -->
<div class="footer">
    Restease Funeral Plans | This certificate is system-generated and valid without alteration.
</div>

</body>
</html>
