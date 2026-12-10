<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Student Individual Inventory - {{ $submission->user?->student_id ?? $submission->id }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 12px;
            color: #333;
            line-height: 1.4;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .mb-1 { margin-bottom: 5px; }
        .mb-2 { margin-bottom: 10px; }
        .mb-4 { margin-bottom: 20px; }
        .mt-4 { margin-top: 20px; }
        .mt-8 { margin-top: 40px; }
        
        .header { border-bottom: 2px solid #2d3748; padding-bottom: 10px; margin-bottom: 20px; }
        .logo { max-width: 80px; }
        
        .section-title {
            background-color: #f7fafc;
            border-left: 4px solid #4a5568;
            padding: 5px 10px;
            font-size: 14px;
            font-weight: bold;
            margin-top: 20px;
            margin-bottom: 10px;
        }

        table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        th, td { padding: 8px; border: 1px solid #e2e8f0; vertical-align: top; }
        th { background-color: #f7fafc; text-align: left; width: 30%; }
        
        .info-table th { width: 25%; }
        
        .response-table th { width: 70%; background-color: #fff; border: 1px solid #cbd5e0; }
        .response-table td { width: 30%; text-align: center; border: 1px solid #cbd5e0; }
        .response-table thead th { background-color: #edf2f7; text-align: left; }
        .response-table thead td { background-color: #edf2f7; font-weight: bold; }
        
        .page-break { page-break-after: always; }
        
        .signature-box {
            border: 1px solid #cbd5e0;
            padding: 15px;
            text-align: center;
            width: 250px;
            margin-top: 10px;
        }
        
        .typed-signature {
            font-size: 28px;
            font-family: 'Dancing Script', 'Times New Roman', cursive, serif;
        }
        
        .drawn-signature {
            max-width: 100%;
            max-height: 80px;
        }

        .footer {
            position: fixed; 
            bottom: -30px; 
            left: 0px; 
            right: 0px;
            height: 30px; 
            font-size: 10px;
            color: #718096;
            text-align: center;
            border-top: 1px solid #e2e8f0;
            padding-top: 5px;
        }
        .page-number:after { content: counter(page); }

        .dass-note {
            font-size: 10px;
            color: #718096;
            font-style: italic;
            margin-top: 5px;
        }
        .tone-danger { color: #991b1b; }
        .tone-warning { color: #92400e; }
        .tone-success { color: #166534; }
        .tone-info { color: #1e3a8a; }
        .tone-neutral { color: #334155; }
    </style>
</head>
<body>
    <div class="footer">
        Submitted at: {{ $submission->submitted_at ? $submission->submitted_at->format('F d, Y h:i A') : 'Draft (Not Yet Submitted)' }} | Page <span class="page-number"></span>
    </div>

    <div class="header text-center">
        <!-- Assume a logo exists at public/images/guidance-logo.png -->
        <h2 class="mb-1">CCT Guidance and Counseling Services Unit</h2>
        <h1 class="mb-1">Student Individual Inventory</h1>
        @php
            $rawYearLevel = trim((string) ($submission->year_level ?: ($submission->user?->year_level ?? '')));
            $yearLevelLabel = $rawYearLevel !== ''
                ? (str_contains(strtolower($rawYearLevel), 'year') ? $rawYearLevel : $rawYearLevel . ' Year')
                : 'N/A';
        @endphp
        <p>Academic Year: <strong>{{ $submission->academic_year }}</strong> | Inventory Form Year: <strong>{{ $yearLevelLabel }}</strong></p>
    </div>

    <div class="section-title">Student Information</div>
    <table class="info-table">
        <tr>
            <th>Name</th>
            <td>{{ $submission->user?->last_name ?? 'N/A' }}, {{ $submission->user?->first_name ?? 'N/A' }} {{ $submission->user?->middle_initial }}</td>
            <th>Student ID</th>
            <td>{{ $submission->user?->student_id ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Program</th>
            <td>
                @if($submission->user?->structuredProgram)
                    {{ $submission->user->structuredProgram->department->name ?? '' }} - {{ $submission->user->structuredProgram->name }}
                @else
                    {{ $submission->user?->program ?? 'N/A' }}
                @endif
            </td>
            <th>Section</th>
            <td>{{ $submission->user?->section ?? ($submission->user?->is_irregular ? 'Irregular (No Fixed Section)' : 'N/A') }}</td>
        </tr>
        <tr>
            <th>Email</th>
            <td>{{ $submission->user?->email ?? 'N/A' }}</td>
            <th>Contact Number</th>
            <td>{{ $submission->user?->contact_number ?? 'N/A' }}</td>
        </tr>
        <tr>
            <th>Birthdate</th>
            <td colspan="3">{{ $submission->user?->birthdate ? \Carbon\Carbon::parse($submission->user->birthdate)->format('F d, Y') : 'N/A' }}</td>
        </tr>
    </table>

    <div class="section-title">Data Privacy Consent</div>
    <div style="border: 1px solid #e2e8f0; padding: 15px; margin-bottom: 20px; background-color: #f7fafc;">
        <p class="mb-2"><strong>Data Privacy Agreement (v{{ $submission->consent_version }})</strong></p>
        <p class="mb-4" style="font-size: 11px;">
            The City College of Tagaytay (CCT) Guidance and Counseling Services Unit is committed to protecting your privacy... 
            (Student consented to the Data Privacy Agreement presented during the inventory process.)
        </p>
        
        <p class="mb-4 font-bold">✓ I have read, understood, and agree to the terms of the Data Privacy Agreement.</p>
        
        <p class="mb-1"><strong>Consent Given At:</strong> {{ $submission->consent_given_at ? \Carbon\Carbon::parse($submission->consent_given_at)->format('F d, Y h:i A') : 'N/A' }}</p>
        
        <div class="signature-box mt-4">
            @if($submission->signature_type === 'drawn' && $submission->signature_data)
                <img src="{{ $submission->signature_data }}" class="drawn-signature" alt="Signature">
            @elseif($submission->signature_type === 'typed' && $submission->signature_data)
                <div class="typed-signature">{{ $submission->signature_data }}</div>
            @else
                <div>No signature recorded</div>
            @endif
            <div style="border-top: 1px solid #cbd5e0; margin-top: 5px; padding-top: 5px; font-size: 10px;">
                Student Signature
            </div>
        </div>
    </div>



    <div class="page-break"></div>

    <div class="header text-center">
        <h2 class="mb-1">Assessment Results &amp; Scores</h2>
        <p>Student: {{ $submission->user?->last_name ?? 'N/A' }}, {{ $submission->user?->first_name ?? 'N/A' }} | ID: {{ $submission->user?->student_id ?? 'N/A' }}</p>
    </div>

    @php
        $categoryMap = isset($categories) ? $categories->keyBy('name') : collect();
    @endphp

    @foreach($scoresByCategory as $categoryName => $scores)
        @php
            $categoryModel = $categoryMap->get($categoryName);
            $isDassCategory = str_contains(strtolower((string) $categoryName), 'dass');
        @endphp
        <div class="section-title">{{ \App\Support\InstrumentLabel::for($categoryName) }}</div>
        <table>
            <thead>
                <tr>
                    <th style="width: 36%;">Subscale / Metric</th>
                    <th style="width: {{ $isDassCategory ? '16%' : '22%' }};">Raw Score</th>
                    @if($isDassCategory)
                        <th style="width: 16%;">Scaled Score</th>
                    @endif
                    <th style="width: {{ $isDassCategory ? '32%' : '42%' }};">Interpretation</th>
                </tr>
            </thead>
            <tbody>
                @foreach($scores as $score)
                    @php
                        $resolved = \App\Support\ScoreInterpretationHelper::resolve($score, $categoryModel, $scores);
                        $toneClass = 'tone-' . ($resolved['tone'] ?? 'neutral');
                    @endphp
                    <tr>
                        <td>{{ \App\Support\ScoreInterpretationHelper::formatSubscale($score->subscale_name) }}</td>
                        <td>{{ $score->raw_score }}</td>
                        @if($isDassCategory)
                            <td>{{ $score->scaled_score }}</td>
                        @endif
                        <td class="font-bold {{ $toneClass }}">
                            {{ $resolved['label'] }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if($isDassCategory)
            <p class="dass-note">* Note: DASS-21 severity labels reflect symptom severity over the past week and do not constitute a clinical diagnosis.</p>
        @endif
    @endforeach

    @if($scoresByCategory->isNotEmpty())
        <p class="dass-note" style="margin-top: 14px;">
            Note: Low / Moderate / High Range labels reflect the student's relative position within each scale's possible raw score span (min-max) for counseling reference, not a clinical diagnosis.
        </p>
    @endif

</body>
</html>
