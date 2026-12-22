<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Reproductive') }} — {{ $reproductiveCase->case_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #1c1917; line-height: 1.4; }
        .header { border-bottom: 2px solid #00685f; padding-bottom: 10px; margin-bottom: 14px; }
        .clinic-name { font-size: 16pt; font-weight: bold; color: #00685f; }
        .report-title { font-size: 11pt; color: #57534e; margin-top: 2px; }
        .grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .card { border: 1px solid #d6d3d1; padding: 8px 10px; vertical-align: top; width: 50%; background: #fafaf9; }
        .section-title { font-size: 11pt; font-weight: bold; color: #00685f; border-bottom: 1px solid #e7e5e4; padding-bottom: 4px; margin: 14px 0 8px 0; }
        table.data { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-bottom: 12px; }
        table.data th { background: #f5f5f4; color: #292524; text-align: left; padding: 6px; border: 1px solid #d6d3d1; }
        table.data td { padding: 6px; border: 1px solid #e7e5e4; vertical-align: top; }
        .badge { display: inline-block; padding: 2px 6px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; font-size: 8pt; font-weight: bold; }
        .ultrasound-grid { margin-top: 6px; }
        .ultrasound-item { display: inline-block; width: 150px; margin-right: 8px; margin-bottom: 8px; text-align: center; border: 1px solid #e7e5e4; padding: 4px; }
        .ultrasound-item img { max-width: 140px; max-height: 110px; }
        .footer { margin-top: 18px; border-top: 1px solid #d6d3d1; padding-top: 8px; font-size: 8.5pt; color: #57534e; }
    </style>
</head>
<body>
    <div class="header">
        <div class="clinic-name">{{ $tenant->name }}</div>
        <div class="report-title">{{ __('Official Reproductive Examination & Breeding Report') }} — <strong>{{ $reproductiveCase->case_number }}</strong></div>
    </div>

    <table class="grid">
        <tr>
            <td class="card">
                <strong>{{ __('Patient') }}</strong><br>
                {{ __('Name') }}: {{ $reproductiveCase->patient?->name_or_tag ?? '—' }}<br>
                {{ __('Species') }}: {{ ucfirst((string) ($reproductiveCase->patient?->species ?? '—')) }}<br>
                {{ __('Breed') }}: {{ $reproductiveCase->patient?->breed ?? '—' }}
            </td>
            <td class="card">
                <strong>{{ __('Owner') }}</strong><br>
                {{ __('Name') }}: {{ $reproductiveCase->patient?->client?->name ?? '—' }}<br>
                {{ __('Phone') }}: {{ $reproductiveCase->patient?->client?->phone_primary ?? '—' }}<br>
                {{ __('Veterinarian') }}: {{ $reproductiveCase->attendingVet?->name ?? $generatedBy }}
            </td>
        </tr>
    </table>

    <table class="data">
        <tr>
            <th>{{ __('Cycle Type') }}</th>
            <td>{{ is_object($reproductiveCase->cycle_type) ? __($reproductiveCase->cycle_type->label()) : $reproductiveCase->cycle_type }}</td>
            <th>{{ __('Status') }}</th>
            <td><span class="badge">{{ is_object($reproductiveCase->status) ? __($reproductiveCase->status->label()) : $reproductiveCase->status }}</span></td>
        </tr>
        <tr>
            <th>{{ __('Sire / Stallion') }}</th>
            <td>{{ $reproductiveCase->sire_name ?? $reproductiveCase->sirePatient?->name_or_tag ?? '—' }}</td>
            <th>{{ __('Breeding Method') }}</th>
            <td>{{ is_object($reproductiveCase->breeding_method) ? __($reproductiveCase->breeding_method->label()) : ($reproductiveCase->breeding_method ?? '—') }}</td>
        </tr>
        <tr>
            <th>{{ __('Insemination Date') }}</th>
            <td>{{ $reproductiveCase->insemination_date?->format('Y-m-d') ?? '—' }}</td>
            <th>{{ __('Expected Delivery Date') }}</th>
            <td>{{ $reproductiveCase->expected_delivery_date?->format('Y-m-d') ?? '—' }}</td>
        </tr>
    </table>

    <div class="section-title">{{ __('Cycle Progression') }}</div>
    <table class="data">
        <thead>
            <tr>
                <th>#</th>
                <th>{{ __('Date') }}</th>
                <th>{{ __('Pregnancy Check') }}</th>
                <th>{{ __('Right Ovary (R. Ovary)') }}</th>
                <th>{{ __('Left Ovary (L. Ovary)') }}</th>
                <th>{{ __('Uterine Edema') }}</th>
                <th>{{ __('Cervix') }}</th>
                <th>{{ __('Uterine Tone') }}</th>
                <th>{{ __('Insemination Time Advice') }}</th>
                <th>{{ __('Next Visit') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reproductiveCase->visits as $visit)
                @php
                    $cervixLabels = collect($visit->cervix ?? [])->map(function ($state): string {
                        $enum = \App\Enums\CervixState::tryFrom((string) $state);

                        return __($enum?->label() ?? (string) $state);
                    })->all();

                    $adviceLabels = collect($visit->insemination_time_advice ?? [])->map(function ($advice): string {
                        $enum = \App\Enums\InseminationTimeAdvice::tryFrom((string) $advice);

                        return __($enum?->label() ?? (string) $advice);
                    })->all();
                @endphp
                <tr>
                    <td>{{ $visit->visit_number }}</td>
                    <td>{{ $visit->visit_date?->format('Y-m-d H:i') }}</td>
                    <td>{{ $visit->pregnancy_check ? __($visit->pregnancy_check->label()) : '—' }}</td>
                    <td>{{ $visit->right_ovary ?? '—' }}</td>
                    <td>{{ $visit->left_ovary ?? '—' }}</td>
                    <td>{{ $visit->uterine_edema ? __($visit->uterine_edema->label()) : '—' }}</td>
                    <td>{{ $cervixLabels !== [] ? implode(', ', $cervixLabels) : '—' }}</td>
                    <td>{{ $visit->uterine_tone ? __($visit->uterine_tone->label()) : '—' }}</td>
                    <td>{{ $adviceLabels !== [] ? implode(', ', $adviceLabels) : '—' }}</td>
                    <td>{{ $visit->next_visit_date?->format('Y-m-d') ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="10">{{ __('No visits recorded yet.') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @foreach ($reproductiveCase->visits as $visit)
        @if ($visit->doseAdministrations->isNotEmpty() || !empty($visit->medications_notes) || !empty($visitMedia[$visit->id]))
            <div class="section-title">{{ __('Reproductive Visit') }} #{{ $visit->visit_number }} — {{ __('Ultrasound Images') }} &amp; {{ __('Medications') }}</div>
            @if ($visit->doseAdministrations->isNotEmpty())
                <table class="data">
                    <thead>
                        <tr><th>{{ __('Medication') }}</th><th>{{ __('Dose') }}</th><th>{{ __('Route') }}</th><th>{{ __('Notes') }}</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($visit->doseAdministrations as $dose)
                            <tr>
                                <td>{{ $dose->product?->name ?? '—' }}</td>
                                <td>{{ $dose->dose_amount_base_units }} {{ $dose->product?->base_unit?->value }}</td>
                                <td>{{ $dose->route_administered ?? '—' }}</td>
                                <td>{{ $dose->clinical_notes ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if (!empty($visit->medications_notes))
                <p><strong>{{ __('Medications') }}:</strong> {{ $visit->medications_notes }}</p>
            @endif
            @if (!empty($visitMedia[$visit->id]))
                <div class="ultrasound-grid">
                    @foreach ($visitMedia[$visit->id] as $img)
                        @if (!empty($img['data_uri']))
                            <div class="ultrasound-item">
                                <img src="{{ $img['data_uri'] }}" alt="{{ $img['title'] }}">
                                <div style="font-size: 7.5pt; margin-top: 2px;">{{ $img['title'] }}</div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        @endif
    @endforeach

    <div class="footer">
        {{ __('Generated by') }} {{ $generatedBy }} &bull; {{ now()->format('Y-m-d H:i') }} &bull; {{ $tenant->name }}
    </div>
</body>
</html>
