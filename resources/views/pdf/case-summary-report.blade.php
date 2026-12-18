@php
    $isRtl = app()->getLocale() === 'ar';

    $caseData = $summary['case'];
    $patientData = $summary['patient'];
    $clientData = $summary['client'];
    $flowsheet = $summary['vitals_flowsheet'];
    $flowsheetColumns = $flowsheet['columns'] ?? [];
    $flowsheetMetrics = $flowsheet['metrics'] ?? [];
    $medicationsLog = $summary['medications_log'] ?? [];
    $mediaTimeline = $summary['media_timeline'] ?? [];
    $visitsTimeline = $summary['visits_timeline'] ?? [];

    $examLabels = [
        'pink_moist' => 'Pink & Moist',
        'pale' => 'Pale',
        'congested' => 'Congested / Red',
        'toxic_line' => 'Toxic Line',
        'icteric' => 'Icteric',
        'cyanotic' => 'Cyanotic',
        'bar' => 'BAR (Bright & Alert)',
        'qar' => 'QAR (Quiet)',
        'depressed' => 'Depressed',
        'obtunded' => 'Obtunded',
        'anxious' => 'Anxious / Colicky',
        'normal' => 'Normal',
        'reduced' => 'Reduced',
        'anorexic' => 'Anorexic / Off Feed',
        'harsh_lung' => 'Harsh Lung Sounds',
        'wheezes' => 'Wheezes',
        'crackles' => 'Crackles',
        'nasal_discharge' => 'Nasal Discharge',
        'cough' => 'Cough',
        'hyperactive' => 'Hyperactive',
        'absent' => 'Absent',
        'none' => 'None',
        'colic' => 'Colic',
        'impaction' => 'Impaction',
        'gas_tympany' => 'Gas / Tympany',
        'diarrhea' => 'Diarrhea',
        'reflux' => 'Gastric Reflux',
        'sound' => 'Sound',
        'stiff' => 'Stiff',
        'reluctant' => 'Reluctant to Move',
        'ataxic' => 'Ataxic',
    ];

    $fmtExam = static function ($v) use ($examLabels): string {
        if ($v === null || $v === '') {
            return '—';
        }
        $key = (string) $v;

        return isset($examLabels[$key])
            ? __($examLabels[$key])
            : ucfirst(str_replace('_', ' ', $key));
    };
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ __('Full Case Flowsheet') }} - {{ $caseData['case_number'] ?? 'Case' }}</title>
    <style>
        body {
            font-family: dejavusans, sans-serif;
            color: #1a202c;
            font-size: 8.5pt;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-bottom: 2px solid #047857;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .clinic-brand {
            font-size: 14pt;
            font-weight: bold;
            color: #047857;
        }
        .clinic-subtitle {
            font-size: 7.5pt;
            color: #64748b;
            margin-top: 2px;
        }
        .report-title {
            font-size: 11.5pt;
            font-weight: bold;
            color: #1e293b;
            margin: 0;
        }
        .report-meta {
            font-size: 7.5pt;
            color: #64748b;
            margin-top: 2px;
        }
        .section-header {
            font-size: 9.5pt;
            font-weight: bold;
            color: #047857;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 3px;
            margin-top: 12px;
            margin-bottom: 6px;
        }
        .summary-card {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
            padding: 7px 9px;
            margin-bottom: 8px;
            page-break-inside: avoid;
        }
        .grid-table {
            width: 100%;
            border-collapse: collapse;
        }
        .grid-table td {
            vertical-align: top;
            padding: 2px 4px;
        }
        .label {
            font-size: 7pt;
            color: #64748b;
            font-weight: bold;
        }
        .value {
            font-size: 8.5pt;
            color: #1e293b;
        }
        .value-strong {
            font-weight: bold;
            color: #0f172a;
        }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 7.8pt;
        }
        .data-table th,
        .data-table td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
            text-align: {{ $isRtl ? 'right' : 'left' }};
            vertical-align: top;
        }
        .data-table th {
            background-color: #ecfdf5;
            color: #065f46;
            font-weight: bold;
        }
        .data-table tr {
            page-break-inside: avoid;
        }
        .flowsheet-chunk {
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .metric-col {
            width: 125px;
            background-color: #f8fafc;
            font-weight: bold;
            color: #1e293b;
        }
        .media-grid {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate;
            border-spacing: 6px;
        }
        .media-card {
            width: 50%;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px;
            background-color: #ffffff;
            vertical-align: top;
            page-break-inside: avoid;
        }
        .media-thumb-wrap {
            text-align: center;
            margin-bottom: 4px;
        }
        .media-card img {
            height: 130px;
            width: auto;
            max-width: 100%;
        }
        .visit-block {
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 8px;
            margin-bottom: 10px;
            background-color: #ffffff;
            page-break-inside: avoid;
        }
        .visit-header {
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        .soap-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 5px 7px;
            margin-top: 4px;
            border-radius: 3px;
            page-break-inside: avoid;
        }
        .muted {
            color: #64748b;
            font-size: 7.5pt;
        }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <div class="clinic-brand">{{ $tenant->name ?? 'VetManager Clinic' }}</div>
                <div class="clinic-subtitle">{{ __('Full Case Flowsheet & Complete Medical Summary') }}</div>
            </td>
            <td style="width: 45%; vertical-align: top; text-align: {{ $isRtl ? 'left' : 'right' }};">
                <p class="report-title">{{ __('CASE') }} {{ $caseData['case_number'] }}</p>
                <div class="report-meta">
                    {{ __('Generated:') }} {{ $fmt->date(now()) }}<br>
                    {{ __('By:') }} {{ $generatedBy }}
                </div>
            </td>
        </tr>
    </table>

    <!-- Case & Patient Overview -->
    <div class="summary-card">
        <table class="grid-table">
            <tr>
                <td style="width: 25%;">
                    <div class="label">{{ __('Patient') }}</div>
                    <div class="value value-strong">{{ $patientData['name_or_tag'] }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="label">{{ __('Species / Breed') }}</div>
                    <div class="value">{{ __(strtolower((string) ($patientData['species'] ?? ''))) }} {{ !empty($patientData['breed']) ? '/ '.$patientData['breed'] : '' }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="label">{{ __('Owner') }}</div>
                    <div class="value">{{ $clientData['name'] ?? '—' }} {{ !empty($clientData['phone']) ? '('.$clientData['phone'].')' : '' }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="label">{{ __('Status / Priority') }}</div>
                    <div class="value value-strong">{{ __(strtolower((string) $caseData['status'])) }} / {{ __(strtolower((string) $caseData['priority'])) }}</div>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <div class="label">{{ __('Chief Complaint') }}</div>
                    <div class="value">{{ $caseData['chief_complaint'] ?: '—' }}</div>
                </td>
                <td>
                    <div class="label">{{ __('Provisional Diagnosis') }}</div>
                    <div class="value">{{ $caseData['provisional_diagnosis'] ?: '—' }}</div>
                </td>
                <td>
                    <div class="label">{{ __('Final Diagnosis') }}</div>
                    <div class="value">{{ $caseData['final_diagnosis'] ?: '—' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- 1. Vitals Flowsheet -->
    <div class="section-header">{{ __('1. Vitals Flowsheet') }} ({{ count($flowsheetColumns) }} {{ __('checks') }})</div>
    @if (count($flowsheetColumns) === 0)
        <p class="muted">{{ __('No visits or vitals recorded for this case.') }}</p>
    @else
        @foreach (array_chunk($flowsheetColumns, 5) as $chunk)
            <div class="flowsheet-chunk">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="metric-col">{{ __('Metric') }}</th>
                            @foreach ($chunk as $col)
                                <th>
                                    {{ $col['visit_title'] }}<br>
                                    <span style="font-weight: normal; font-size: 6.8pt;">
                                        {{ $col['recorded_at'] ? $fmt->date(\Carbon\Carbon::parse($col['recorded_at'])) : '—' }}
                                    </span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($flowsheetMetrics as $metric)
                            <tr>
                                <td class="metric-col">
                                    {{ __($metric['label']) }}
                                    @if ($metric['unit'] !== '')
                                        <span class="muted">({{ $metric['unit'] }})</span>
                                    @endif
                                </td>
                                @foreach ($chunk as $col)
                                    <td>{{ $col['vitals'][$metric['key']] ?? '—' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif

    <!-- 2. Medications & Doses Log -->
    <div class="section-header">{{ __('2. Medications & Dose Administrations') }} ({{ count($medicationsLog) }})</div>
    @if (count($medicationsLog) === 0)
        <p class="muted">{{ __('No medications administered for this case.') }}</p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th>{{ __('Date & Time') }}</th>
                    <th>{{ __('Visit') }}</th>
                    <th>{{ __('Medication') }}</th>
                    <th>{{ __('Dose') }}</th>
                    <th>{{ __('Route') }}</th>
                    <th>{{ __('Administered By') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($medicationsLog as $dose)
                    <tr>
                        <td>{{ $dose['administered_at'] ? $fmt->date(\Carbon\Carbon::parse($dose['administered_at'])) : '—' }}</td>
                        <td>{{ $dose['visit_title'] }}</td>
                        <td class="value-strong">{{ $dose['product_name'] }}</td>
                        <td>{{ $dose['dose_amount'] }} {{ $dose['base_unit'] }}</td>
                        <td>{{ $dose['route'] ?: '—' }}</td>
                        <td>{{ $dose['administered_by'] ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <!-- 3. Visual Progress Gallery -->
    <div class="section-header">{{ __('3. Visual Progress Gallery') }} ({{ count($mediaTimeline) }})</div>
    @if (count($mediaTimeline) === 0)
        <p class="muted">{{ __('No diagnostic images recorded for this case.') }}</p>
    @else
        <table class="media-grid">
            @foreach (array_chunk($mediaTimeline, 2) as $pair)
                <tr>
                    @foreach ($pair as $media)
                        <td class="media-card">
                            @if (!empty($media['pdf_data_uri']))
                                <div class="media-thumb-wrap">
                                    <img src="{{ $media['pdf_data_uri'] }}" alt="{{ $media['title'] ?? 'Clinical Image' }}" style="height: 130px; width: auto; max-width: 100%;">
                                </div>
                            @else
                                <div class="muted" style="padding: 16px 0; text-align: center;">[{{ __('Image unavailable offline') }}]</div>
                            @endif
                            <div class="value-strong">{{ $media['title'] ?: __('Diagnostic Image') }}</div>
                            <div class="muted">
                                {{ $media['visit_title'] }} &bull;
                                {{ $media['visit_date'] ? $fmt->date(\Carbon\Carbon::parse($media['visit_date'])) : '—' }}
                            </div>
                        </td>
                    @endforeach
                    @if (count($pair) === 1)
                        <td style="width: 48%;"></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <!-- 4. Chronological Visits Log -->
    <div class="section-header">{{ __('4. Chronological Visits Timeline') }} ({{ count($visitsTimeline) }})</div>
    @if (count($visitsTimeline) === 0)
        <p class="muted">{{ __('No visits recorded for this case.') }}</p>
    @else
        @foreach ($visitsTimeline as $index => $visit)
            <div class="visit-block">
                <div class="visit-header">
                    <table class="grid-table">
                        <tr>
                            <td style="width: 65%;">
                                <span class="value-strong">#{{ $index + 1 }} &mdash; {{ $visit['title'] }}</span>
                                <span class="muted">({{ __(strtolower((string) $visit['visit_type'])) }})</span>
                            </td>
                            <td style="width: 35%; text-align: {{ $isRtl ? 'left' : 'right' }};">
                                <span class="muted">{{ $visit['visit_date'] ? $fmt->date(\Carbon\Carbon::parse($visit['visit_date'])) : '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" class="muted">
                                {{ __('Doctors:') }} {{ !empty($visit['veterinarians']) ? implode(', ', $visit['veterinarians']) : '—' }}
                                &bull; {{ __('Status:') }} {{ __(strtolower((string) $visit['status'])) }}
                                @if ($visit['is_signed'])
                                    &bull; {{ __('SIGNED') }}
                                @endif
                            </td>
                        </tr>
                    </table>
                </div>

                @if (!empty($visit['reason_for_visit']))
                    <div style="margin-bottom: 4px;">
                        <span class="label">{{ __('Reason:') }}</span>
                        <span class="value">{{ $visit['reason_for_visit'] }}</span>
                    </div>
                @endif

                @foreach ($visit['progress_notes'] as $note)
                    <div class="soap-box">
                        <div class="muted" style="margin-bottom: 3px;">
                            <strong>{{ __('SOAP Check') }}</strong> &bull; {{ __('Dr.') }} {{ $note['vet_name'] ?? __('Attending') }}
                            &bull; {{ $note['created_at'] ? $fmt->date(\Carbon\Carbon::parse($note['created_at'])) : '' }}
                        </div>
                        @if (!empty($note['subjective_notes']))
                            <div><strong>{{ __('History:') }}</strong> {{ $note['subjective_notes'] }}</div>
                        @endif
                        @if (!empty($note['objective_notes']))
                            <div><strong>{{ __('Notes:') }}</strong> {{ $note['objective_notes'] }}</div>
                        @endif
                        @if (!empty($note['assessment_notes']))
                            <div><strong>{{ __('Diagnosis:') }}</strong> {{ $note['assessment_notes'] }}</div>
                        @endif
                        @if (!empty($note['plan_notes']))
                            <div><strong>{{ __('Treatment Plan:') }}</strong> {{ $note['plan_notes'] }}</div>
                        @endif
                        @if (!empty($note['exam_findings']))
                            <div class="muted" style="margin-top: 3px;">
                                @if (!empty($note['exam_findings']['respiratory']['check']))
                                    {{ __('Resp') }}: {{ $fmtExam($note['exam_findings']['respiratory']['check']) }} &bull;
                                @endif
                                @if (!empty($note['exam_findings']['gastrointestinal']['gut_sounds']))
                                    {{ __('Gut') }}: {{ $fmtExam($note['exam_findings']['gastrointestinal']['gut_sounds']) }} &bull;
                                @endif
                                @if (!empty($note['exam_findings']['gastrointestinal']['digestive_disorder']) && $note['exam_findings']['gastrointestinal']['digestive_disorder'] !== 'none')
                                    {{ __('GI') }}: {{ $fmtExam($note['exam_findings']['gastrointestinal']['digestive_disorder']) }} &bull;
                                @endif
                                @if (!empty($note['exam_findings']['musculoskeletal']['lameness_degree']))
                                    {{ __('Lameness') }}: {{ $note['exam_findings']['musculoskeletal']['lameness_degree'] }}
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    @endif
</body>
</html>
