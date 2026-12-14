@php
    $formDate = optional($start?->form_date ?? $start?->created_at)->format('m/d/Y');
    $dateStarted = optional($start?->date_started)->format('m/d/Y');
    $dateCompleted = optional($start?->date_completed)->format('m/d/Y');

    $startKycSole = collect($startKycSole ?? []);
    $startKycIndividual = collect($startKycIndividual ?? []);
    $startKycJuridical = collect($startKycJuridical ?? []);
    $isSoleKyc = ($startKycOrganization === 'sole_proprietorship' || $startKycOrganization === 'sole')
        || ($startKycOrganization === 'unknown' && $startKycSole->isNotEmpty() && $startKycJuridical->isEmpty());
    $isIndividualKyc = in_array($startKycOrganization, ['individual'], true);
    $activeKycItems = ($isSoleKyc ? $startKycSole : ($isIndividualKyc ? $startKycIndividual : $startKycJuridical))
        ->filter(fn ($item) => is_array($item) && (bool) ($item['required'] ?? ($item['auto_checked'] ?? false)))
        ->values();

    $startStatus = $currentStartStatus ?? ($start?->status ?? 'Draft');

    // Split KYC items into 2 columns for neat table layout
    $kycArray = $activeKycItems->values()->all();
    $halfCount = (int) ceil(count($kycArray) / 2);
    $leftKyc = array_slice($kycArray, 0, $halfCount);
    $rightKyc = array_slice($kycArray, $halfCount);
    $maxKycRows = max(count($leftKyc), count($rightKyc));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>START Form</title>
    <style>
        @page { size: A4 portrait; margin: 8mm 8mm 16mm; }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #0f172a;
            font-size: 8.5px;
            margin: 0;
            padding: 0;
            line-height: 1.35;
            background: #ffffff;
        }
        .sheet {
            width: 188mm;
            margin: 0 auto;
            border: 1.5px solid #0f2744;
            background: #ffffff;
            padding: 0;
        }
        .top-section {
            padding: 8px 12px 10px 12px;
        }
        .status-row {
            width: 100%;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 4px;
            margin-bottom: 7px;
        }
        .status-row td {
            vertical-align: middle;
            font-size: 8px;
        }
        .status-badge {
            display: inline-block;
            background: #e2e8f0;
            color: #334155;
            font-weight: bold;
            font-size: 7.5px;
            padding: 1.5px 8px;
            border-radius: 8px;
            margin-left: 4px;
        }
        .admin-note {
            text-align: right;
            font-weight: bold;
            color: #64748b;
            font-size: 8px;
            letter-spacing: 0.5px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 7px;
        }
        .brand-logo {
            font-family: "Times New Roman", Georgia, serif;
            font-size: 17px;
            font-weight: bold;
            line-height: 1.1;
            color: #0f172a;
        }
        .brand-amp {
            color: #2563eb;
            font-style: italic;
            font-weight: 600;
        }
        .main-title {
            text-align: center;
            font-family: "Times New Roman", Georgia, serif;
            font-weight: bold;
            font-size: 14px;
            line-height: 1.15;
            color: #0a192f;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .sub-code {
            text-align: center;
            font-size: 7.5px;
            color: #475569;
            margin-top: 2px;
            font-family: monospace, sans-serif;
            font-weight: 600;
        }
        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
        }
        .meta-grid td {
            vertical-align: top;
            padding: 1px 5px;
        }
        .meta-item {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }
        .meta-label {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #334155;
            white-space: nowrap;
            padding-right: 5px;
            vertical-align: bottom;
        }
        .meta-val {
            border-bottom: 1px solid #0f172a;
            font-size: 8px;
            color: #0f172a;
            width: 100%;
            vertical-align: bottom;
            padding-bottom: 1px;
            min-height: 12px;
        }
        .section-bar {
            background: #0d3b66;
            color: #ffffff;
            text-align: center;
            padding: 4px 6px;
            font-family: "Times New Roman", Georgia, serif;
            font-weight: bold;
            font-size: 10.5px;
            letter-spacing: 0.5px;
            border-top: 1.5px solid #0f2744;
            border-bottom: 1px solid #0f2744;
        }
        .subhead-bar {
            background: #e0e7ff;
            text-align: center;
            border-bottom: 1px solid #0f2744;
            padding: 3px 6px;
            font-size: 8px;
            font-weight: bold;
            font-style: italic;
            color: #1e3a8a;
        }
        .kyc-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1.5px solid #0f2744;
            background: #ffffff;
        }
        .kyc-table td {
            width: 50%;
            vertical-align: middle;
            padding: 2.5px 12px;
            font-size: 8px;
            color: #1e293b;
        }
        .chk-box {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1px solid #475569;
            text-align: center;
            line-height: 8.5px;
            font-size: 7.5px;
            margin-right: 5px;
            vertical-align: middle;
            background: #ffffff;
        }
        .chk-box.checked {
            background: #3b82f6;
            color: #ffffff;
            font-weight: bold;
            border-color: #1d4ed8;
        }
        .matrix-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1.5px solid #0f2744;
            background: #ffffff;
        }
        .matrix-table th, .matrix-table td {
            border: 1px solid #cbd5e1;
            padding: 3.5px 5px;
            font-size: 7.5px;
            vertical-align: middle;
        }
        .matrix-table th {
            background: #eef4ff;
            font-weight: bold;
            color: #07162d;
            text-align: center;
            border-bottom: 1px solid #0f2744;
            padding: 4px 5px;
        }
        .matrix-table td.center {
            text-align: center;
        }
        .matrix-table tr:first-child td {
            border-top: none;
        }
        .clearance-title {
            text-align: center;
            font-family: "Times New Roman", Georgia, serif;
            font-weight: bold;
            font-size: 11px;
            letter-spacing: 0.8px;
            color: #0a192f;
            border-bottom: 1px solid #0f2744;
            padding: 3.5px;
            background: #ffffff;
        }
        .clearance-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1.5px solid #0f2744;
            background: #ffffff;
        }
        .clearance-table td {
            border-right: 1px solid #cbd5e1;
            border-bottom: 1px solid #cbd5e1;
            padding: 4px 6px;
            vertical-align: top;
            font-size: 7.5px;
        }
        .clearance-table td:last-child {
            border-right: none;
        }
        .clearance-role {
            font-weight: bold;
            font-size: 7px;
            text-transform: uppercase;
            text-align: center;
            color: #334155;
            min-height: 15px;
        }
        .clearance-name {
            font-weight: bold;
            font-size: 8px;
            color: #0f172a;
            text-align: center;
            margin-top: 8px;
            min-height: 12px;
        }
        .sig-line {
            border-top: 1px solid #0f172a;
            text-align: center;
            font-size: 6.5px;
            color: #475569;
            padding-top: 2px;
            margin-top: 5px;
        }
        .custodian-title {
            text-align: center;
            font-size: 7.5px;
            font-style: italic;
            color: #475569;
            margin-bottom: 4px;
        }
        .custodian-name {
            text-align: center;
            font-weight: bold;
            font-size: 8px;
            color: #0f172a;
        }
        .date-row {
            margin-bottom: 4px;
            font-size: 7.5px;
        }
        .date-line {
            display: inline-block;
            border-bottom: 1px solid #0f172a;
            min-width: 75px;
            padding-bottom: 1px;
        }
        .rejection-wrap {
            padding: 6px 10px 8px 10px;
            background: #ffffff;
        }
        .rejection-label {
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #1e293b;
            margin-bottom: 3.5px;
        }
        .rejection-box {
            border: 1px solid #94a3b8;
            border-radius: 3px;
            min-height: 28px;
            padding: 4px 6px;
            font-size: 7.5px;
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="top-section">
            {{-- TOP STATUS BAR --}}
            <table class="status-row">
                <tr>
                    <td style="width: 50%;">
                        START Status: <span class="status-badge">{{ $startStatus }}</span>
                    </td>
                    <td class="admin-note" style="width: 50%;">
                        ADMIN APPROVAL REQUIRED
                    </td>
                </tr>
            </table>

            {{-- HEADER --}}
            <table class="header-table">
                <tr>
                    <td style="width: 28%; vertical-align: middle;">
                        <img src="{{ 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('images/imaglogo.png'))) }}" alt="John Kelly &amp; Company" style="height: 44px; width: auto; max-width: 100%; display: block;">
                    </td>
                    <td style="width: 44%; vertical-align: middle;">
                        <div class="main-title">
                            SERVICE TASK ACTIVATION AND<br>ROUTING TRACKER (START)
                        </div>
                        <div class="sub-code">
                            CASA-F-010-v1.0-07.16.26
                        </div>
                    </td>
                    <td style="width: 28%;"></td>
                </tr>
            </table>

            {{-- METADATA 3-COLUMN TABLE --}}
            <table class="meta-grid">
                <tr>
                    {{-- Column 1 --}}
                    <td style="width: 38%;">
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">CLIENT NAME:</td>
                                <td class="meta-val">{{ $project->client_name ?: ($contactName ?: '') }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">BUSINESS NAME:</td>
                                <td class="meta-val">{{ $project->business_name ?: '' }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">CONDEAL REF NO.:</td>
                                <td class="meta-val">{{ $project->deal?->deal_code ?: ($project->project_code ?: '') }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">SERVICE AREA:</td>
                                <td class="meta-val">{{ $project->service_area ?: '' }}</td>
                            </tr>
                        </table>
                    </td>

                    {{-- Column 2 --}}
                    <td style="width: 34%;">
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">PRODUCT:</td>
                                <td class="meta-val">{{ $project->products ?: '—' }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label" style="vertical-align: top; padding-top: 1px;">SERVICES:</td>
                                <td class="meta-val">{{ $project->services ?: '—' }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">ENGAGEMENT TYPE:</td>
                                <td class="meta-val">{{ $project->engagement_type ?: '' }}</td>
                            </tr>
                        </table>
                    </td>

                    {{-- Column 3 --}}
                    <td style="width: 28%;">
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">DATE:</td>
                                <td class="meta-val">{{ $formDate }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">DATE STARTED:</td>
                                <td class="meta-val">{{ $dateStarted ?: '' }}</td>
                            </tr>
                        </table>
                        <table class="meta-item">
                            <tr>
                                <td class="meta-label">DATE COMPLETED:</td>
                                <td class="meta-val">{{ $dateCompleted ?: '' }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>

        {{-- SECTION: CLIENT DUE DILIGENCE (KYC) DOCUMENTS --}}
        <div class="section-bar">
            Client Due Diligence (KYC) Documents
        </div>
        <div class="subhead-bar">
            {{ $isSoleKyc ? 'SOLE / NATURAL PERSON / INDIVIDUAL' : ($isIndividualKyc ? 'INDIVIDUAL' : 'JURIDICAL ENTITY (Corporation / OPC / Partnership / Cooperative)') }}
        </div>

        <table class="kyc-table">
            @for ($i = 0; $i < $maxKycRows; $i++)
                @php
                    $leftItem = $leftKyc[$i] ?? null;
                    $rightItem = $rightKyc[$i] ?? null;
                @endphp
                <tr>
                    <td>
                        @if ($leftItem)
                            @php $isLProvided = ($leftItem['status'] ?? '') === 'provided'; @endphp
                            <span class="chk-box {{ $isLProvided ? 'checked' : '' }}">
                                @if ($isLProvided) &#10003; @else &nbsp; @endif
                            </span>
                            <span>{{ $leftItem['label'] ?? '' }}</span>
                        @endif
                    </td>
                    <td>
                        @if ($rightItem)
                            @php $isRProvided = ($rightItem['status'] ?? '') === 'provided'; @endphp
                            <span class="chk-box {{ $isRProvided ? 'checked' : '' }}">
                                @if ($isRProvided) &#10003; @else &nbsp; @endif
                            </span>
                            <span>{{ $rightItem['label'] ?? '' }}</span>
                        @endif
                    </td>
                </tr>
            @endfor
        </table>

        {{-- SECTION: ENGAGEMENT-SPECIFIC REQUIREMENTS --}}
        <div class="section-bar">
            Engagement-Specific Requirements
        </div>

        <table class="matrix-table">
            <thead>
                <tr>
                    <th style="width: 4%;">No.</th>
                    <th style="width: 26%;">Requirement / Document</th>
                    <th style="width: 9%;">Notes</th>
                    <th style="width: 12%;">Purpose</th>
                    <th style="width: 10%;">Provided By</th>
                    <th style="width: 13%;">Submitted To</th>
                    <th style="width: 13%;">Assigned To</th>
                    <th style="width: 13%;">Timeline</th>
                </tr>
            </thead>
            <tbody>
                @foreach (collect($startReqs) as $index => $item)
                    <tr>
                        <td class="center">{{ $index + 1 }}</td>
                        <td>{{ $item['requirement'] ?? '' }}</td>
                        <td class="center">{{ $item['notes'] ?: '—' }}</td>
                        <td>{{ $item['purpose'] ?? '' }}</td>
                        <td class="center">{{ $item['provided_by'] ?? '' }}</td>
                        <td class="center">{{ $item['submitted_to'] ?? '' }}</td>
                        <td class="center">{{ $item['assigned_to'] ?? '' }}</td>
                        <td class="center">{{ $item['timeline'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- SECTION: CLEARANCE --}}
        <div class="clearance-title">
            CLEARANCE
        </div>

        <table class="clearance-table">
            <tr>
                <td style="width: 25%;">
                    <div class="clearance-role">ASSIGNED TO REGULAR/PROJECT TEAM LEAD</div>
                    <div class="clearance-name">{{ !empty($startClearance['assigned_team_lead']) ? $startClearance['assigned_team_lead'] : '—' }}</div>
                    <div class="sig-line">Signature over Printed Name</div>
                </td>
                <td style="width: 25%;">
                    <div class="clearance-role">LEAD CONSULTANT CONFIRMED</div>
                    <div class="clearance-name">{{ $startClearance['lead_consultant_confirmed'] ?? '' }}</div>
                    <div class="sig-line">Signature over Printed Name</div>
                </td>
                <td style="width: 25%;">
                    <div class="clearance-role">LEAD ASSOCIATE ASSIGNED</div>
                    <div class="clearance-name">{{ $startClearance['lead_associate_assigned'] ?? '' }}</div>
                    <div class="sig-line">Signature over Printed Name</div>
                </td>
                <td style="width: 25%;">
                    <div class="clearance-role">SALES &amp; MARKETING</div>
                    <div class="clearance-name">{{ $startClearance['sales_marketing'] ?? '' }}</div>
                    <div class="sig-line">Signature over Printed Name</div>
                </td>
            </tr>
            <tr>
                <td colspan="3" style="text-align: center; padding: 4px;">
                    <div class="custodian-title">Record Custodian (Name and Signature)</div>
                    <div class="custodian-name">{{ $startClearance['record_custodian_name'] ?? 'Record Custodian' }}</div>
                    <div class="sig-line" style="width: 60%; margin: 6px auto 0 auto;"></div>
                </td>
                <td style="vertical-align: middle;">
                    <div class="date-row">
                        <strong>Date Recorded:</strong>
                        <span class="date-line">{{ !empty($startClearance['date_recorded']) ? \Illuminate\Support\Carbon::parse($startClearance['date_recorded'])->format('m/d/Y') : $formDate }}</span>
                    </div>
                    <div class="date-row" style="margin-top: 8px;">
                        <strong>Date Signed:</strong>
                        <span class="date-line">{{ !empty($startClearance['date_signed']) ? \Illuminate\Support\Carbon::parse($startClearance['date_signed'])->format('m/d/Y') : '' }}</span>
                    </div>
                </td>
            </tr>
        </table>

        {{-- SECTION: REJECTION / HOLD REASON --}}
        <div class="rejection-wrap">
            <div class="rejection-label">
                REJECTION / HOLD REASON
            </div>
            <div class="rejection-box">
                @if (!empty($deal?->rejection_reason))
                    <span style="color: #dc2626;">{{ $deal->rejection_reason }}</span>
                @elseif (!empty($deal?->hold_reason))
                    <span style="color: #d97706;">{{ $deal->hold_reason }}</span>
                @endif
            </div>
        </div>
    </div>
</body>
</html>
