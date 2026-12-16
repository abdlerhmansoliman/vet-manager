<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Full Case Flowsheet &amp; Summary - {{ $summary['case']['case_number'] ?? 'Case' }}</title>
    <style>
        @page {
            margin: 14mm 12mm 18mm 12mm;
        }
        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            color: #1a202c;
            font-size: 8.5pt;
            line-height: 1.4;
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
            text-transform: uppercase;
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
            text-align: right;
        }
        .report-meta {
            font-size: 7.5pt;
            color: #64748b;
            margin-top: 2px;
            text-align: right;
        }
        .section-header {
            font-size: 9.5pt;
            font-weight: bold;
            color: #047857;
            text-transform: uppercase;
            letter-spacing: 0.4px;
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
            text-transform: uppercase;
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
            text-align: left;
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
            width: 120px;
            background-color: #f8fafc;
            font-weight: bold;
            color: #1e293b;
        }
        .media-card {
            display: inline-block;
            width: 47%;
            margin: 0 2% 8px 0;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 6px;
            background-color: #ffffff;
            vertical-align: top;
            page-break-inside: avoid;
        }
        .media-card img {
            max-width: 100%;
            max-height: 150px;
            display: block;
            margin-bottom: 4px;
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
    @php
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
        $fmtExam = fn ($v) => ($v === null || $v === '') ? '—' : ($examLabels[(string) $v] ?? ucfirst(str_replace('_', ' ', (string) $v)));
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 55%;">
                <div class="clinic-brand">{{ $tenant->name ?? 'VetManager Clinic' }}</div>
                <div class="clinic-subtitle">Full Case Flowsheet &amp; Complete Medical Summary</div>
            </td>
            <td style="width: 45%;">
                <p class="report-title">CASE {{ $caseData['case_number'] }}</p>
                <div class="report-meta">
                    Generated: {{ $fmt->date(now()) }}<br>
                    By: {{ $generatedBy }}
                </div>
            </td>
        </tr>
    </table>

    <!-- Case & Patient Overview -->
    <div class="summary-card">
        <table class="grid-table">
            <tr>
                <td style="width: 25%;">
                    <div class="label">Patient</div>
                    <div class="value value-strong">{{ $patientData['name_or_tag'] }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="label">Species / Breed</div>
                    <div class="value">{{ $patientData['species'] }} {{ $patientData['breed'] ? '/ '.$patientData['breed'] : '' }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="label">Owner</div>
                    <div class="value">{{ $clientData['name'] ?? '—' }} {{ !empty($clientData['phone']) ? '('.$clientData['phone'].')' : '' }}</div>
                </td>
                <td style="width: 25%;">
                    <div class="label">Status / Priority</div>
                    <div class="value value-strong">{{ strtoupper((string) $caseData['status']) }} / {{ strtoupper((string) $caseData['priority']) }}</div>
                </td>
            </tr>
            <tr>
                <td colspan="2">
                    <div class="label">Chief Complaint</div>
                    <div class="value">{{ $caseData['chief_complaint'] ?: '—' }}</div>
                </td>
                <td>
                    <div class="label">Provisional Diagnosis</div>
                    <div class="value">{{ $caseData['provisional_diagnosis'] ?: '—' }}</div>
                </td>
                <td>
                    <div class="label">Final Diagnosis</div>
                    <div class="value">{{ $caseData['final_diagnosis'] ?: '—' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <!-- 1. Vitals Flowsheet -->
    <div class="section-header">1. Vitals Flowsheet ({{ count($flowsheetColumns) }} checks)</div>
    @if (count($flowsheetColumns) === 0)
        <p class="muted">No visits or vitals recorded for this case.</p>
    @else
        @foreach (array_chunk($flowsheetColumns, 5) as $chunk)
            <div class="flowsheet-chunk">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="metric-col">Metric</th>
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
                                    {{ $metric['label'] }}
                                    @if ($metric['unit'] !== '')
                                        <span class="muted">({{ $metric['unit'] }})</span>
                                    @endif
                                </td>
                                @foreach ($chunk as $col)
                                    @php $rawVal = $col['vitals'][$metric['key']] ?? null; @endphp
                                    <td>{{ in_array($metric['key'], ['mucous_membrane', 'general_attitude', 'appetite'], true) ? $fmtExam($rawVal) : ($rawVal ?? '—') }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif

    <!-- 2. Medications & Doses Log -->
    <div class="section-header">2. Medications &amp; Dose Administrations ({{ count($medicationsLog) }})</div>
    @if (count($medicationsLog) === 0)
        <p class="muted">No medications administered for this case.</p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Visit</th>
                    <th>Medication</th>
                    <th>Dose</th>
                    <th>Route</th>
                    <th>Administered By</th>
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
    <div class="section-header">3. Visual Progress Gallery ({{ count($mediaTimeline) }})</div>
    @if (count($mediaTimeline) === 0)
        <p class="muted">No diagnostic images recorded for this case.</p>
    @else
        <div>
            @foreach ($mediaTimeline as $media)
                <div class="media-card">
                    @if (!empty($media['pdf_data_uri']))
                        <img src="{{ $media['pdf_data_uri'] }}" alt="{{ $media['title'] ?? 'Clinical Image' }}">
                    @else
                        <div class="muted" style="padding: 16px 0; text-align: center;">[Image unavailable offline]</div>
                    @endif
                    <div class="value-strong">{{ $media['title'] ?: 'Diagnostic Image' }}</div>
                    <div class="muted">
                        {{ $media['visit_title'] }} &bull;
                        {{ $media['visit_date'] ? $fmt->date(\Carbon\Carbon::parse($media['visit_date'])) : '—' }}
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <!-- 4. Chronological Visits Log -->
    <div class="section-header">4. Chronological Visits Timeline ({{ count($visitsTimeline) }})</div>
    @if (count($visitsTimeline) === 0)
        <p class="muted">No visits recorded for this case.</p>
    @else
        @foreach ($visitsTimeline as $index => $visit)
            <div class="visit-block">
                <div class="visit-header">
                    <table class="grid-table">
                        <tr>
                            <td style="width: 65%;">
                                <span class="value-strong">#{{ $index + 1 }} &mdash; {{ $visit['title'] }}</span>
                                <span class="muted">({{ strtoupper((string) $visit['visit_type']) }})</span>
                            </td>
                            <td style="width: 35%; text-align: right;">
                                <span class="muted">{{ $visit['visit_date'] ? $fmt->date(\Carbon\Carbon::parse($visit['visit_date'])) : '—' }}</span>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" class="muted">
                                Doctors: {{ !empty($visit['veterinarians']) ? implode(', ', $visit['veterinarians']) : '—' }}
                                &bull; Status: {{ strtoupper((string) $visit['status']) }}
                                @if ($visit['is_signed'])
                                    &bull; SIGNED
                                @endif
                            </td>
                        </tr>
                    </table>
                </div>

                @if (!empty($visit['reason_for_visit']))
                    <div style="margin-bottom: 4px;">
                        <span class="label">Reason:</span>
                        <span class="value">{{ $visit['reason_for_visit'] }}</span>
                    </div>
                @endif

                @foreach ($visit['progress_notes'] as $note)
                    <div class="soap-box">
                        <div class="muted" style="margin-bottom: 3px;">
                            <strong>SOAP Check</strong> &bull; Dr. {{ $note['vet_name'] ?? 'Attending' }}
                            &bull; {{ $note['created_at'] ? $fmt->date(\Carbon\Carbon::parse($note['created_at'])) : '' }}
                        </div>
                        @if (!empty($note['subjective_notes']))
                            <div><strong>History:</strong> {{ $note['subjective_notes'] }}</div>
                        @endif
                        @if (!empty($note['objective_notes']))
                            <div><strong>Notes:</strong> {{ $note['objective_notes'] }}</div>
                        @endif
                        @if (!empty($note['assessment_notes']))
                            <div><strong>Diagnosis:</strong> {{ $note['assessment_notes'] }}</div>
                        @endif
                        @if (!empty($note['plan_notes']))
                            <div><strong>Treatment Plan:</strong> {{ $note['plan_notes'] }}</div>
                        @endif
                        @if (!empty($note['exam_findings']))
                            <div class="muted" style="margin-top: 3px;">
                                @if (!empty($note['exam_findings']['respiratory']['check']))
                                    Resp: {{ $fmtExam($note['exam_findings']['respiratory']['check']) }} &bull;
                                @endif
                                @if (!empty($note['exam_findings']['gastrointestinal']['gut_sounds']))
                                    Gut: {{ $fmtExam($note['exam_findings']['gastrointestinal']['gut_sounds']) }} &bull;
                                @endif
                                @if (!empty($note['exam_findings']['gastrointestinal']['digestive_disorder']) && $note['exam_findings']['gastrointestinal']['digestive_disorder'] !== 'none')
                                    GI: {{ $fmtExam($note['exam_findings']['gastrointestinal']['digestive_disorder']) }} &bull;
                                @endif
                                @if (!empty($note['exam_findings']['musculoskeletal']['lameness_degree']))
                                    Lameness: {{ $note['exam_findings']['musculoskeletal']['lameness_degree'] }}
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
