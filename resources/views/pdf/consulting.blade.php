@php
    $logoFilePath = public_path('images/imaglogo.png');
    $logoUrl = asset('images/imaglogo.png');
    $dealCode = $deal->deal_code ?: ('DEAL-' . sprintf('%04d', $deal->id));
    $contactName = $contactName ?? ($deal->contact ? trim($deal->contact->first_name . ' ' . $deal->contact->last_name) : ($deal->contact_name ?: '-'));
    $companyName = $companyName ?? ($deal->companyRecord?->company_name ?: ($deal->company ?: ($deal->customer_type === 'Individual' ? 'Individual Client' : '-')));
    $contactPosition = $contactPosition ?? $deal->getResolvedContactPosition();
    $contactNumber = $contactNumber ?? $deal->getResolvedContactNumber();
    $email = $deal->email ?: ($deal->contact?->email ?: '-');
    $address = $deal->address ?: ($deal->contact?->contact_address ?: ($deal->contact?->company_address ?: ($deal->company_address ?: '-')));
    $consultant = $consultantName ?? ($deal->assigned_consultant ?: ($deal->lead_consultant ?: ($deal->owner_name ?: 'System Consultant')));
    $associate = $associateName ?? ($deal->assigned_associate ?: ($deal->lead_associate_assigned ?: 'None Assigned'));
    $dateDisplay = $date ?? ($deal->consultation_date ? $deal->consultation_date->format('F d, Y') : ($deal->created_at ? $deal->created_at->format('F d, Y') : date('F d, Y')));
    $records = $consultationRecords ?? ($deal->consultation_records ?? []);
    $notes = $deal->consultant_notes ?: '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consulting Form — {{ $dealCode }}</title>
    <style>
        @page {
            size: A4;
            margin: 8mm;
        }
        body {
            margin: 0;
            background: #eef2f7;
            color: #0f172a;
            font-family: "Times New Roman", Georgia, serif;
            font-size: 11px;
            line-height: 1.25;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .shell {
            width: 206mm;
            max-width: 100%;
            margin: 0 auto;
            padding: 12px;
        }
        .toolbar {
            margin: 0 auto 12px;
            width: 206mm;
            max-width: 100%;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }
        .toolbar-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 14px;
            border: 1px solid #1d4ed8;
            background: #1d4ed8;
            color: #fff;
            text-decoration: none;
            font: 600 12px Arial, sans-serif;
            border-radius: 4px;
            cursor: pointer;
        }
        .sheet {
            background: #fff;
            width: 188mm;
            margin: 0 auto;
            box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
            padding: 3mm;
        }
        .sheet-frame {
            border: 1.5px solid #334155;
            overflow: hidden;
            background: #fff;
        }
        .sheet *, .sheet *::before, .sheet *::after { box-sizing: border-box; }
        .head {
            display: table;
            width: 100%;
            border-bottom: 1.5px solid #334155;
            padding: 12px 14px 10px;
        }
        .head-left {
            display: table-cell;
            vertical-align: middle;
            width: 50%;
        }
        .head-right {
            display: table-cell;
            vertical-align: middle;
            text-align: right;
            width: 50%;
        }
        .brand-title {
            font-family: Arial, sans-serif;
            font-size: 16px;
            font-weight: 800;
            color: #1e3a8a;
            letter-spacing: -0.2px;
            margin: 0;
        }
        .brand-sub {
            font-family: Arial, sans-serif;
            font-size: 9.5px;
            color: #64748b;
            margin: 2px 0 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .doc-title {
            font-family: Arial, sans-serif;
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.3px;
            margin: 0;
            text-transform: uppercase;
        }
        .doc-ref {
            font-family: Arial, sans-serif;
            font-size: 11px;
            color: #475569;
            margin-top: 3px;
        }
        .banner {
            background: #1e3a8a;
            color: #ffffff;
            font-family: Arial, sans-serif;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            padding: 5px 12px;
            border-top: 1px solid #334155;
            border-bottom: 1px solid #334155;
        }
        .grid-row {
            display: table;
            width: 100%;
            border-bottom: 1px solid #cbd5e1;
        }
        .cell {
            display: table-cell;
            padding: 6px 10px;
            vertical-align: top;
            border-right: 1px solid #cbd5e1;
        }
        .cell:last-child {
            border-right: none;
        }
        .cell-w25 { width: 25%; }
        .cell-w33 { width: 33.333%; }
        .cell-w50 { width: 50%; }
        .cell-w100 { width: 100%; }
        .lbl {
            display: block;
            font-family: Arial, sans-serif;
            font-size: 8.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            letter-spacing: 0.4px;
            margin-bottom: 3px;
        }
        .val {
            font-size: 11px;
            color: #0f172a;
            font-weight: 500;
            line-height: 1.35;
        }
        .val-bold {
            font-weight: 700;
            color: #1e293b;
        }
        .text-block {
            padding: 10px 12px;
            min-height: 48px;
            font-size: 11px;
            line-height: 1.45;
            color: #1e293b;
            background: #ffffff;
        }
        .consult-item-card {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            margin: 8px 12px 10px;
            padding: 10px 12px;
            background: #f8fafc;
        }
        .consult-item-title {
            font-family: Arial, sans-serif;
            font-size: 12px;
            font-weight: 700;
            color: #1e3a8a;
            margin-bottom: 4px;
        }
        .consult-item-meta {
            font-size: 10px;
            color: #64748b;
            margin-bottom: 8px;
        }
        .consult-item-notes {
            font-size: 11px;
            line-height: 1.4;
            color: #334155;
            white-space: pre-line;
        }
        .sign-area {
            display: table;
            width: 100%;
            border-top: 1px solid #334155;
            margin-top: 16px;
        }
        .sign-col {
            display: table-cell;
            width: 50%;
            padding: 16px 20px 20px;
            vertical-align: top;
            border-right: 1px solid #cbd5e1;
        }
        .sign-col:last-child {
            border-right: none;
        }
        .sign-line {
            margin-top: 36px;
            border-top: 1px solid #475569;
            padding-top: 4px;
            text-align: center;
        }
        .sign-name {
            font-family: Arial, sans-serif;
            font-size: 11px;
            font-weight: 700;
            color: #0f172a;
            text-transform: uppercase;
        }
        .sign-role {
            font-size: 9.5px;
            color: #64748b;
        }
        @media print {
            .toolbar { display: none !important; }
            body { background: #fff !important; }
            .sheet { width: 100% !important; box-shadow: none !important; padding: 0 !important; }
        }
    </style>
</head>
<body>
    <div class="shell">
        <div class="toolbar">
            <button type="button" class="toolbar-button" onclick="window.print()">Print / Save PDF</button>
        </div>

        <div class="sheet">
            <div class="sheet-frame">

                {{-- Header --}}
                <div class="head">
                    <div class="head-left">
                        <h1 class="brand-title">JOHN KELLY &amp; COMPANY</h1>
                        <p class="brand-sub">Management Consulting · Legal &amp; Tax Solutions</p>
                    </div>
                    <div class="head-right">
                        <div class="doc-title">Consulting Form</div>
                        <div class="doc-ref">Deal Ref: <strong>{{ $dealCode }}</strong> · Date: {{ $dateDisplay }}</div>
                    </div>
                </div>

                {{-- Client Information Banner --}}
                <div class="banner">1. Client &amp; Company Information</div>

                <div class="grid-row">
                    <div class="cell cell-w50">
                        <span class="lbl">Client / Company Name</span>
                        <div class="val val-bold">{{ $companyName }}</div>
                    </div>
                    <div class="cell cell-w50">
                        <span class="lbl">Client Type</span>
                        <div class="val">{{ $deal->customer_type ?: 'Business' }}</div>
                    </div>
                </div>

                <div class="grid-row">
                    <div class="cell cell-w33">
                        <span class="lbl">Contact Person Name</span>
                        <div class="val val-bold">{{ $contactName }}</div>
                    </div>
                    <div class="cell cell-w33">
                        <span class="lbl">Position / Designation</span>
                        <div class="val">{{ $contactPosition }}</div>
                    </div>
                    <div class="cell cell-w33">
                        <span class="lbl">Contact Number</span>
                        <div class="val val-bold">{{ $contactNumber }}</div>
                    </div>
                </div>

                <div class="grid-row">
                    <div class="cell cell-w50">
                        <span class="lbl">Email Address</span>
                        <div class="val">{{ $email }}</div>
                    </div>
                    <div class="cell cell-w50">
                        <span class="lbl">Office / Client Address</span>
                        <div class="val">{{ $address }}</div>
                    </div>
                </div>

                {{-- Consultation Session Details --}}
                <div class="banner">2. Consultation Session Details</div>

                <div class="grid-row">
                    <div class="cell cell-w33">
                        <span class="lbl">Lead Consultant</span>
                        <div class="val val-bold">{{ $consultant }}</div>
                    </div>
                    <div class="cell cell-w33">
                        <span class="lbl">Assigned Associate</span>
                        <div class="val">{{ $associate }}</div>
                    </div>
                    <div class="cell cell-w33">
                        <span class="lbl">Consultation Date</span>
                        <div class="val val-bold">{{ $dateDisplay }}</div>
                    </div>
                </div>

                <div class="grid-row">
                    <div class="cell cell-w50">
                        <span class="lbl">Service Area / Scope Discussed</span>
                        <div class="val">{{ $deal->service_area ?: 'Corporate Compliance, Legal & Tax Services' }}</div>
                    </div>
                    <div class="cell cell-w50">
                        <span class="lbl">Deal Pipeline Stage</span>
                        <div class="val">{{ $deal->pipeline_stage ?: 'Consultation' }}</div>
                    </div>
                </div>

                {{-- Consultation Findings & Notes --}}
                <div class="banner">3. Consultation Findings, Assessment &amp; Scope</div>

                @if(!empty($records) && is_array($records))
                    @foreach($records as $rec)
                        <div class="consult-item-card">
                            <div class="consult-item-title">{{ $rec['title'] ?? ($deal->deal_title ?: 'Consultation Session') }}</div>
                            <div class="consult-item-meta">
                                Date: {{ $rec['date'] ?? $dateDisplay }} · Consultant: {{ $rec['consultant'] ?? $consultant }}
                                @if(!empty($rec['associate']))
                                    · Associate: {{ $rec['associate'] }}
                                @endif
                            </div>
                            <div class="consult-item-notes">
                                {{ $rec['notes'] ?? ($notes ?: 'Consultation requirements and client scope recorded.') }}
                            </div>
                        </div>
                    @endforeach
                @else
                    <div class="text-block">
                        <span class="lbl">Consultant Discussion Notes</span>
                        <div class="val" style="margin-top: 4px;">
                            {{ $notes ?: ($deal->deal_title ? "Initial consultation conducted regarding {$deal->deal_title}. Scope of requirements, regulatory compliance, and timeline discussed." : 'Consultation requirements and client scope recorded.') }}
                        </div>
                    </div>
                @endif

                {{-- Recommendations & Next Steps --}}
                <div class="banner">4. Recommended Next Steps &amp; Action Plan</div>

                <div class="text-block">
                    <div class="val">
                        @if($deal->next_action)
                            <strong>Immediate Next Action:</strong> {{ $deal->next_action }}
                            @if($deal->client_preferred_completion_date)
                                (Target Date: {{ $deal->client_preferred_completion_date->format('M d, Y') }})
                            @endif
                        @else
                            Proceed to proposal preparation and services pricing confirmation based on agreed consulting scope.
                        @endif
                    </div>
                </div>

                {{-- Signatures --}}
                <div class="sign-area">
                    <div class="sign-col">
                        <span class="lbl">Prepared &amp; Facilitated By:</span>
                        <div class="sign-line">
                            <div class="sign-name">{{ $consultant }}</div>
                            <div class="sign-role">Lead Consultant · John Kelly &amp; Company</div>
                        </div>
                    </div>
                    <div class="sign-col">
                        <span class="lbl">Acknowledged &amp; Conforme:</span>
                        <div class="sign-line">
                            <div class="sign-name">{{ $contactName }}</div>
                            <div class="sign-role">{{ $contactPosition }} · {{ $companyName }}</div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</body>
</html>
