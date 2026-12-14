@php
    $data = $dealFormData ?? [];
    $dealInfo = $deal ?? [];
    $detailInfo = $detail ?? [];
    $logoFilePath = public_path('images/imaglogo.png');
    $logoSrc = is_file($logoFilePath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoFilePath))
        : asset('images/imaglogo.png');

    $text = static function ($key, $fallback = '-') use ($data): string {
        $value = $data[$key] ?? null;

        if (is_string($value) && strlen($value) >= 2 && $value[0] === '[') {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }

        if (is_array($value)) {
            $value = collect($value)
                ->flatten()
                ->filter(fn ($item) => filled($item))
                ->map(fn ($item) => trim((string) $item))
                ->filter()
                ->implode(', ');
        }

        return filled($value) ? (string) $value : $fallback;
    };

    $listText = static function (array $values, string $fallback = '-'): string {
        $normalized = collect($values)
            ->map(function ($v) {
                if (is_string($v) && strlen($v) >= 2 && $v[0] === '[') {
                    $decoded = json_decode($v, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
                return $v;
            })
            ->flatten()
            ->filter(fn ($item) => filled($item))
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();

        return $normalized === [] ? $fallback : implode(', ', $normalized);
    };

    $formatDate = static function ($value, string $fallback = '-'): string {
        if (! filled($value) || $value === '-') {
            return $fallback;
        }

        try {
            return \Illuminate\Support\Carbon::parse((string) $value)->format('M d, Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    };

    $money = static function ($value): string {
        if (! filled($value) || $value === '-') {
            return 'P0.00';
        }

        $raw = str_replace(['P', ',', ' '], '', (string) $value);
        if (is_numeric($raw)) {
            return 'P' . number_format((float) $raw, 2);
        }

        return (string) $value;
    };

    $statusMap = is_array($data['requirements_status_map'] ?? null) ? $data['requirements_status_map'] : [];
    $customReqs = is_array($data['client_requirements_custom'] ?? null) ? $data['client_requirements_custom'] : [];
    $requiredActions = collect($data['required_actions_options'] ?? [])
        ->merge($data['required_actions_custom'] ?? [])
        ->merge(is_array($data['required_actions'] ?? null) ? $data['required_actions'] : [])
        ->filter(fn ($item) => filled($item))
        ->map(fn ($item) => trim(str_replace('Custom: ', '', (string) $item)))
        ->filter()
        ->values()
        ->all();
    $requiredActionText = $listText($requiredActions);

    $serviceArea = $listText([
        $data['service_area_options'] ?? [],
        collect($data['service_area_other'] ?? [])->map(fn ($item) => 'Others: ' . trim((string) $item))->all(),
    ], $text('service_area'));

    $services = $listText([
        $data['service_options'] ?? [],
        collect($data['service_identification_custom'] ?? [])->map(fn ($item) => 'Custom: ' . trim((string) $item))->all(),
    ], $text('services'));

    $products = $listText([
        $data['product_options'] ?? [],
        collect($data['products_other_entries'] ?? [])->map(fn ($item) => 'Custom: ' . trim((string) $item))->all(),
    ], $text('products'));

    $supportRequired = $listText([
        $data['support_required_options'] ?? [],
        collect($data['support_required_custom'] ?? [])->map(fn ($item) => trim((string) $item))->all(),
    ], $text('support_required'));

    $requirementRows = [
        'client_contact_form' => 'Client Contact Form',
        'deal_form' => 'Deal Form',
        'business_information_form' => 'Business Information Form',
        'client_information_form' => 'Client Information Form',
        'service_task_activation_routing_tracker' => 'Service Task Activation & Routing Tracker (Start)',
    ];

    $companyDisplay = $text('company_name');
    if ($companyDisplay === '-' && is_string($dealInfo['company_name'] ?? null) && filled($dealInfo['company_name'])) {
        $companyDisplay = $dealInfo['company_name'];
    }

    $totalValDisplay = $money(
        $data['total_value']
        ?? ($data['deal_value']
        ?? ($data['total_estimated_engagement_value']
        ?? ($dealInfo['value'] ?? null)))
    );
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Consulting and Deal Form</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 6.5mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            background: #ffffff;
            color: #0f172a;
            font-family: "Times New Roman", Georgia, serif;
            font-size: 9.5px;
            line-height: 1.25;
        }
        .sheet-frame {
            width: 100%;
            border: 1.5px solid #1e293b;
            background: #ffffff;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .head-table td {
            padding: 7px 10px;
            border-bottom: 1px solid #1e293b;
            vertical-align: middle;
        }
        .brand-logo {
            height: 40px;
            width: auto;
        }
        .doc-title {
            text-align: right;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 16px;
            font-weight: 700;
            text-transform: uppercase;
            color: #0f172a;
            margin: 0;
        }
        .doc-meta {
            text-align: right;
            font-size: 9.5px;
            color: #0f172a;
            margin-top: 3px;
        }
        .section-bar {
            background: #102d79;
            color: #ffffff;
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 4.5px 8px;
            border-bottom: 1px solid #1e293b;
        }
        .grid-table td,
        .req-table th,
        .req-table td {
            border-right: 1px solid #1e293b;
            border-bottom: 1px solid #1e293b;
            padding: 5px 6px;
            vertical-align: top;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .grid-table tr td:last-child,
        .req-table tr th:last-child,
        .req-table tr td:last-child {
            border-right: 0;
        }
        .lbl {
            display: block;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #0f172a;
            line-height: 1.1;
            margin-bottom: 2px;
        }
        .val {
            display: block;
            font-size: 9.5px;
            line-height: 1.25;
            color: #0f172a;
        }
        .row-sm td {
            height: 28px;
        }
        .row-md td {
            height: 36px;
        }
        .row-lg td {
            height: 44px;
        }
        .req-table th {
            background: #f8fafc;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8px;
            font-weight: 700;
            text-transform: uppercase;
            text-align: left;
            color: #0f172a;
            padding: 4.5px 6px;
        }
        .req-table td {
            font-size: 9px;
            padding: 4.5px 6px;
        }
        .footer-note {
            padding: 4px 8px;
            font-size: 8px;
            color: #475569;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="sheet-frame">
        <table class="head-table">
            <tr>
                <td style="width: 42%;">
                    @if (is_file($logoFilePath))
                        <img src="{{ $logoSrc }}" alt="John Kelly and Company" class="brand-logo">
                    @else
                        <strong>John Kelly &amp; Company</strong>
                    @endif
                </td>
                <td style="width: 58%;">
                    <div class="doc-title">Consulting &amp; Deal Form</div>
                    <div class="doc-meta">
                        Deal No. {{ $text('deal_no', $dealInfo['deal_code'] ?? ('DEAL-' . ($dealInfo['id'] ?? ''))) }}
                        &nbsp;&nbsp;&nbsp;
                        Date {{ optional($generatedAt ?? null)->format('m/d/Y') ?? $text('header_date', now()->format('m/d/Y')) }}
                    </div>
                </td>
            </tr>
        </table>

        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 34%;"><span class="lbl">Deal Name</span><span class="val">{{ $text('deal_name', $dealInfo['deal_name'] ?? '-') }}</span></td>
                <td style="width: 19%;"><span class="lbl">Stage</span><span class="val">{{ $text('stage', $dealInfo['stage'] ?? '-') }}</span></td>
                <td style="width: 24%;"><span class="lbl">Engagement Type</span><span class="val">{{ $text('engagement_type') }}</span></td>
                <td style="width: 23%;"><span class="lbl">Total Value</span><span class="val">{{ $totalValDisplay }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Contact Information</div>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 12%;"><span class="lbl">Salutation</span><span class="val">{{ $text('salutation') }}</span></td>
                <td style="width: 22%;"><span class="lbl">First Name</span><span class="val">{{ $text('first_name') }}</span></td>
                <td style="width: 13%;"><span class="lbl">Middle Initial</span><span class="val">{{ $text('middle_initial') }}</span></td>
                <td style="width: 22%;"><span class="lbl">Last Name</span><span class="val">{{ $text('last_name') }}</span></td>
                <td style="width: 16%;"><span class="lbl">Name Extension</span><span class="val">{{ $text('name_extension') }}</span></td>
                <td style="width: 15%;"><span class="lbl">Sex</span><span class="val">{{ $text('sex') }}</span></td>
            </tr>
        </table>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 18%;"><span class="lbl">Date of Birth</span><span class="val">{{ $formatDate($data['date_of_birth'] ?? null) }}</span></td>
                <td style="width: 28%;"><span class="lbl">Email Address</span><span class="val">{{ $text('email', $detailInfo['email_address'] ?? '-') }}</span></td>
                <td style="width: 22%;"><span class="lbl">Mobile Number</span><span class="val">{{ $text('mobile', $detailInfo['contact_number'] ?? '-') }}</span></td>
                <td style="width: 32%;"><span class="lbl">Position / Designation</span><span class="val">{{ $text('position', $detailInfo['contact_person_position'] ?? '-') }}</span></td>
            </tr>
        </table>
        <table class="grid-table">
            <tr class="row-lg">
                <td style="width: 42%;"><span class="lbl">Address</span><span class="val">{{ $text('address') }}</span></td>
                <td style="width: 24%;"><span class="lbl">Company</span><span class="val">{{ $companyDisplay }}</span></td>
                <td style="width: 34%;"><span class="lbl">Company Address</span><span class="val">{{ $text('company_address') }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Service Identification</div>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 50%;"><span class="lbl">Service Area</span><span class="val">{{ $serviceArea }}</span></td>
                <td style="width: 50%;"><span class="lbl">Services</span><span class="val">{{ $services }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Products</div>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 50%;"><span class="lbl">Products / Deliverables</span><span class="val">{{ $products }}</span></td>
                <td style="width: 50%;"><span class="lbl">Scope of Work</span><span class="val">{{ $text('scope_of_work') }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Client Requirements</div>
        <table class="req-table">
            <tr>
                <th style="width: 44%;">Requirement</th>
                <th style="width: 19%;">Provided</th>
                <th style="width: 19%;">Pending</th>
                <th style="width: 18%;">Required Action</th>
            </tr>
            @foreach ($requirementRows as $key => $label)
                @php $status = strtolower((string) ($statusMap[$key] ?? '')); @endphp
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ $status === 'provided' ? 'Yes' : '-' }}</td>
                    <td>{{ $status === 'pending' ? 'Yes' : '-' }}</td>
                    <td>{{ $requiredActionText }}</td>
                </tr>
            @endforeach
            @foreach ($customReqs as $customReq)
                @php
                    $cLabel = (string) ($customReq['label'] ?? '');
                    $cStatus = strtolower((string) ($customReq['status'] ?? 'pending'));
                @endphp
                @if ($cLabel !== '')
                    <tr>
                        <td>Other: {{ $cLabel }}</td>
                        <td>{{ $cStatus === 'provided' ? 'Yes' : '-' }}</td>
                        <td>{{ $cStatus === 'pending' ? 'Yes' : '-' }}</td>
                        <td>{{ $requiredActionText }}</td>
                    </tr>
                @endif
            @endforeach
        </table>

        <div class="section-bar">Timeline &amp; Assessment</div>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 25%;"><span class="lbl">Planned Start Date</span><span class="val">{{ $formatDate($data['planned_start_date'] ?? null) }}</span></td>
                <td style="width: 25%;"><span class="lbl">Estimated Duration</span><span class="val">{{ $text('estimated_duration') }}</span></td>
                <td style="width: 25%;"><span class="lbl">Estimated Completion Date</span><span class="val">{{ $formatDate($data['estimated_completion_date'] ?? null) }}</span></td>
                <td style="width: 25%;"><span class="lbl">Confirmed Delivery Date</span><span class="val">{{ $formatDate($data['confirmed_delivery_date'] ?? null) }}</span></td>
            </tr>
        </table>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 35%;"><span class="lbl">Timeline Notes</span><span class="val">{{ $text('timeline_notes') }}</span></td>
                <td style="width: 23%;"><span class="lbl">Service Complexity</span><span class="val">{{ $text('service_complexity') }}</span></td>
                <td style="width: 42%;"><span class="lbl">Professional Support Required</span><span class="val">{{ $supportRequired }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Fees &amp; Payment</div>
        <table class="grid-table">
            <tr class="row-md">
                <td style="width: 25%;"><span class="lbl">Professional Fee</span><span class="val">{{ $money($data['estimated_professional_fee'] ?? ($data['professional_fee'] ?? null)) }}</span></td>
                <td style="width: 25%;"><span class="lbl">Government Fees</span><span class="val">{{ $money($data['estimated_government_fees'] ?? ($data['government_fees'] ?? null)) }}</span></td>
                <td style="width: 25%;"><span class="lbl">Service Support Fee</span><span class="val">{{ $money($data['estimated_service_support_fee'] ?? ($data['service_support_fee'] ?? null)) }}</span></td>
                <td style="width: 25%;"><span class="lbl">Payment Terms</span><span class="val">{{ $text('payment_terms') }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Proposal &amp; Internal Assignment</div>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 34%;"><span class="lbl">Proposal Decision</span><span class="val">{{ $text('proposal_decision') }}</span></td>
                <td style="width: 33%;"><span class="lbl">Decline Reason</span><span class="val">{{ $text('decline_reason') }}</span></td>
                <td style="width: 33%;"><span class="lbl">Service Department / Unit</span><span class="val">{{ $text('service_department_unit') }}</span></td>
            </tr>
        </table>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 50%;"><span class="lbl">Assigned Consultant</span><span class="val">{{ $text('assigned_consultant') }}</span></td>
                <td style="width: 50%;"><span class="lbl">Assigned Associate</span><span class="val">{{ $text('assigned_associate') }}</span></td>
            </tr>
        </table>

        <div class="section-bar">Notes &amp; Approval</div>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 50%;"><span class="lbl">Consultant Notes</span><span class="val">{{ $text('consultant_notes') }}</span></td>
                <td style="width: 50%;"><span class="lbl">Associate Notes</span><span class="val">{{ $text('associate_notes') }}</span></td>
            </tr>
        </table>
        <table class="grid-table">
            <tr class="row-sm">
                <td style="width: 26%;"><span class="lbl">Prepared By</span><span class="val">{{ $text('prepared_by') }}</span></td>
                <td style="width: 24%;"><span class="lbl">Reviewed By</span><span class="val">{{ $text('reviewed_by') }}</span></td>
                <td style="width: 24%;"><span class="lbl">Date</span><span class="val">{{ $formatDate($data['internal_date'] ?? null, $text('internal_date')) }}</span></td>
                <td style="width: 26%;"><span class="lbl">Client Fullname &amp; Signature</span><span class="val">{{ $text('client_fullname_signature') }}</span></td>
            </tr>
        </table>
        <table class="grid-table">
            <tr class="row-md">
                <td style="width: 16%;"><span class="lbl">Referred / Closed By</span><span class="val">{{ $text('referred_closed_by') }}</span></td>
                <td style="width: 17%;"><span class="lbl">Sales &amp; Marketing</span><span class="val">{{ $text('internal_sales_marketing') }}</span></td>
                <td style="width: 17%;"><span class="lbl">Lead Consultant</span><span class="val">{{ $text('lead_consultant') }}</span></td>
                <td style="width: 17%;"><span class="lbl">Lead Associate</span><span class="val">{{ $text('lead_associate_assigned') }}</span></td>
                <td style="width: 16%;"><span class="lbl">Finance</span><span class="val">{{ $text('internal_finance') }}</span></td>
                <td style="width: 17%;"><span class="lbl">President</span><span class="val">{{ $text('internal_president') }}</span></td>
            </tr>
        </table>

        <div class="footer-note">John Kelly &amp; Company</div>
    </div>
</body>
</html>
