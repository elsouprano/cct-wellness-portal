@section('title', 'Analytics Dashboard')
<x-staff-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-2xl font-bold text-foreground">Analytics Dashboard</h2>
                <p class="text-foreground/60 text-sm mt-1">Summary of submitted Student Individual Inventories for counseling reference (not individual diagnoses).</p>
            </div>
            
            <a href="{{ route('analytics.export', request()->query()) }}"
               data-confirm-password
               data-confirm-action="analytics.export_csv"
               data-confirm-title="Export Analytics Report"
               data-confirm-message="Enter your current password to export the analytics CSV report."
               class="btn-primary flex items-center justify-center gap-2 w-full sm:w-auto shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                Export CSV Report
            </a>
        </div>
    </x-slot>

    <!-- Filters -->
    <div class="bg-white rounded-2xl border border-border p-4 sm:p-6 shadow-sm mb-6">
        <form method="GET" action="{{ route('analytics.index') }}" class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-8 gap-4">
            <!-- Academic Year -->
            <div class="col-span-1">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">Academic Year</label>
                <select name="academic_year" class="input-field py-2 text-sm w-full">
                    <option value="">All Years</option>
                    @foreach($academicYears as $ay)
                        <option value="{{ $ay->label }}" {{ $filters['academic_year'] === $ay->label ? 'selected' : '' }}>{{ $ay->label }}</option>
                    @endforeach
                </select>
            </div>
            
            <!-- Year Level -->
            <div class="col-span-1">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">Year Level</label>
                <select name="year_level" class="input-field py-2 text-sm w-full">
                    <option value="">All Levels</option>
                    <option value="1st" {{ $filters['year_level'] == '1st' ? 'selected' : '' }}>1st Year</option>
                    <option value="2nd" {{ $filters['year_level'] == '2nd' ? 'selected' : '' }}>2nd Year</option>
                    <option value="3rd" {{ $filters['year_level'] == '3rd' ? 'selected' : '' }}>3rd Year</option>
                    <option value="4th" {{ $filters['year_level'] == '4th' ? 'selected' : '' }}>4th Year</option>
                </select>
            </div>

            <!-- School -->
            <div class="col-span-1">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">School</label>
                <select name="department_id" class="input-field py-2 text-sm w-full">
                    <option value="">All Schools</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}" {{ $filters['department_id'] == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Program -->
            <div class="col-span-1">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">Program</label>
                <select name="program_id" class="input-field py-2 text-sm w-full">
                    <option value="">All Programs</option>
                    @foreach($programs as $prog)
                        <option value="{{ $prog->id }}" {{ $filters['program_id'] == $prog->id ? 'selected' : '' }}>{{ $prog->code ?? $prog->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Section -->
            <div class="col-span-1">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">Section</label>
                <select name="section" class="input-field py-2 text-sm w-full">
                    <option value="">All Sections</option>
                    @foreach($sections as $sec)
                        <option value="{{ $sec }}" {{ $filters['section'] === $sec ? 'selected' : '' }}>{{ $sec }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Date From -->
            <div class="col-span-1">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">Date From</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="input-field py-2 text-sm w-full">
            </div>

            <!-- Date To / Submit -->
            <div class="col-span-1 md:col-span-1 lg:col-span-2 flex flex-col">
                <label class="block text-xs font-semibold text-foreground/70 uppercase tracking-wider mb-1.5">Date To</label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="input-field py-2 text-sm w-full">
                    <button type="submit" class="btn-primary py-2 px-6 shadow-none whitespace-nowrap w-full sm:w-auto justify-center">Filter</button>
                </div>
            </div>
        </form>
    </div>

    <!-- Academic-Year Participation Summary Bar -->
    @if(!empty($filters['academic_year']))
        @php
            $hasChartSubFilters = !empty($filters['year_level'])
                || !empty($filters['department_id'])
                || !empty($filters['program_id'])
                || !empty($filters['section'])
                || !empty($filters['date_from'])
                || !empty($filters['date_to']);
        @endphp
        <div class="bg-white rounded-2xl border border-border px-5 py-3.5 shadow-xs mb-8 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div>
                <div class="font-semibold text-foreground">
                    A.Y. {{ $filters['academic_year'] }} Participation Summary (Full Academic Year &mdash; Authorized Scope)
                </div>
                @if($hasChartSubFilters)
                    <div class="text-[11px] text-foreground/60 mt-0.5">
                        Reflects all eligible students in your authorized scope for this academic year; charts below reflect active filters.
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-3 text-foreground/75">
                <span>Submitted: <strong class="text-success">{{ number_format($participationSummary['submittedCount']) }}</strong></span>
                <span class="text-border">&bull;</span>
                <span>In Progress (Draft): <strong class="text-primary">{{ number_format($participationSummary['inProgressCount']) }}</strong></span>
                <span class="text-border">&bull;</span>
                @if($participationSummary['isCurrentAcademicYear'])
                    <span>Not Started: <strong class="text-warning">{{ number_format($participationSummary['notStartedCount'] ?? 0) }}</strong></span>
                    <span class="text-border">&bull;</span>
                    <span>Completion: <strong class="text-foreground">{{ $participationSummary['completionPercentage'] !== null ? $participationSummary['completionPercentage'] . '%' : '—' }}</strong></span>
                @else
                    <span class="text-foreground/60 italic">Historical completion % unavailable (historical enrollment not recorded)</span>
                @endif
            </div>
        </div>
    @endif

    <!-- Institutional Reports Panel -->
    @php
        $institutionalReports = \App\Services\InstitutionalReportService::reportCatalog();
    @endphp
    <div class="bg-white rounded-2xl border border-border p-5 sm:p-6 shadow-xs mb-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
            <div>
                <h3 class="text-base font-bold text-foreground">Institutional Reports</h3>
                <p class="text-xs text-foreground/60 mt-0.5">
                    Aggregate PDF and CSV exports scoped to your current filters and authorized schools. No individual student identities or responses are included.
                </p>
            </div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            @foreach($institutionalReports as $reportKey => $reportInfo)
                <div class="rounded-xl border border-border bg-surface-subtle/40 p-4 flex flex-col justify-between gap-4">
                    <div>
                        <h4 class="text-sm font-bold text-foreground">{{ $reportInfo['title'] }}</h4>
                        <p class="text-xs text-foreground/60 mt-1">{{ $reportInfo['subtitle'] }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('reports.export.pdf', array_merge(['reportType' => $reportKey], request()->query())) }}"
                           data-confirm-password
                           data-confirm-action="reports.export_pdf"
                           data-confirm-title="Export {{ $reportInfo['title'] }} (PDF)"
                           data-confirm-message="Enter your current password to download this aggregate institutional PDF report."
                           class="btn-primary text-xs px-3 py-1.5 shadow-none">
                            Export PDF
                        </a>
                        <a href="{{ route('reports.export.csv', array_merge(['reportType' => $reportKey], request()->query())) }}"
                           data-confirm-password
                           data-confirm-action="reports.export_csv"
                           data-confirm-title="Export {{ $reportInfo['title'] }} (CSV)"
                           data-confirm-message="Enter your current password to download this aggregate institutional CSV report."
                           class="btn-secondary text-xs px-3 py-1.5 shadow-none">
                            Export CSV
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Charts Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <!-- Chart 1: DASS-21 Distribution -->
        <div class="bg-white rounded-2xl border border-border p-6 shadow-sm">
            <h3 class="text-lg font-bold text-foreground mb-4">DASS-21 Severity Distribution</h3>
            <div class="relative h-72">
                <canvas id="dass21Chart"></canvas>
            </div>
        </div>

        <!-- Chart 2: Completion Trend -->
        <div class="bg-white rounded-2xl border border-border p-6 shadow-sm">
            <h3 class="text-lg font-bold text-foreground mb-4">Submission Trends</h3>
            <div class="relative h-72">
                <canvas id="trendChart"></canvas>
            </div>
        </div>

        <!-- Chart 3: Learning Styles -->
        <div class="bg-white rounded-2xl border border-border p-6 shadow-sm">
            <h3 class="text-lg font-bold text-foreground">Learning Style Distribution</h3>
            <p class="text-xs text-foreground/60 mb-4">Count of students by dominant learning preference (ties shown as Multimodal)</p>
            <div class="relative h-72">
                <canvas id="learningStyleChart"></canvas>
            </div>
        </div>

        <!-- Chart 4: Flags -->
        <div class="bg-white rounded-2xl border border-border p-6 shadow-sm">
            <h3 class="text-lg font-bold text-foreground mb-4">Response-Quality Flag Breakdown</h3>
            <div class="relative h-72">
                <canvas id="flagChart"></canvas>
            </div>
        </div>
        
        <!-- Chart 5A: Comparison by Program -->
        <div class="bg-white rounded-2xl border border-border p-6 shadow-sm">
            <h3 class="text-lg font-bold text-foreground mb-4">Average DASS-21 Scores by Program</h3>
            <div class="relative h-80">
                <canvas id="programComparisonChart"></canvas>
            </div>
        </div>

        <!-- Chart 5B: Comparison by Section -->
        <div class="bg-white rounded-2xl border border-border p-6 shadow-sm">
            <h3 class="text-lg font-bold text-foreground mb-4">Average DASS-21 Scores by Section</h3>
            <div class="relative h-80">
                <canvas id="sectionComparisonChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Chart.js and Initialization -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>
    <script nonce="{{ $cspNonce }}">
        document.addEventListener('DOMContentLoaded', function() {
            // Shared colors matching MASTER.md sage/earthy palette
            const palette = {
                primary: '#4c6b5d',
                secondary: '#8e9f85',
                accent: '#d4a373',
                danger: '#c87979',
                warning: '#e2b36b',
                muted: '#e9ece7',
                dark: '#2c3e35'
            };
            
            const severityColors = {
                'Normal': palette.secondary,
                'Mild': palette.warning,
                'Moderate': palette.accent,
                'Severe': '#b55a5a', // darker danger
                'Extremely Severe': palette.danger
            };

            // 1. DASS-21 Severity Distribution (Grouped Bar Chart)
            const dass21Raw = @json($dass21Data);
            const subscales = [...new Set(dass21Raw.map(d => d.subscale_name))];
            const severities = ['Normal', 'Mild', 'Moderate', 'Severe', 'Extremely Severe'];
            
            const dass21Datasets = severities.map(severity => {
                return {
                    label: severity,
                    backgroundColor: severityColors[severity],
                    data: subscales.map(subscale => {
                        const match = dass21Raw.find(d => d.subscale_name === subscale && d.severity_label === severity);
                        return match ? match.count : 0;
                    })
                };
            });

            new Chart(document.getElementById('dass21Chart'), {
                type: 'bar',
                data: {
                    labels: subscales,
                    datasets: dass21Datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true } },
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { family: 'Inter' } } } }
                }
            });

            // 2. Trend Chart (Line Chart)
            const trendRaw = @json($trendData);
            new Chart(document.getElementById('trendChart'), {
                type: 'line',
                data: {
                    labels: trendRaw.map(d => d.date),
                    datasets: [{
                        label: 'Submissions',
                        data: trendRaw.map(d => d.count),
                        borderColor: palette.primary,
                        backgroundColor: palette.primary + '33', // 20% opacity
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true } },
                    plugins: { legend: { display: false } }
                }
            });

            // 3. Learning Style (Doughnut Chart — students by dominant preference)
            const lsRaw = @json($learningStyleData);
            new Chart(document.getElementById('learningStyleChart'), {
                type: 'doughnut',
                data: {
                    labels: lsRaw.map(d => d.subscale_name),
                    datasets: [{
                        label: 'Students',
                        data: lsRaw.map(d => d.student_count),
                        backgroundColor: [palette.primary, palette.secondary, palette.accent, palette.warning]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'right', labels: { font: { family: 'Inter' } } } }
                }
            });

            // 4. Flags (Stacked Bar Chart)
            const flagRaw = @json($flagData);
            const flagTypes = [...new Set(flagRaw.map(d => d.flag_type))];
            
            const reviewedData = flagTypes.map(type => {
                const match = flagRaw.find(d => d.flag_type === type && d.is_reviewed == 1);
                return match ? match.count : 0;
            });
            const unreviewedData = flagTypes.map(type => {
                const match = flagRaw.find(d => d.flag_type === type && d.is_reviewed == 0);
                return match ? match.count : 0;
            });

            new Chart(document.getElementById('flagChart'), {
                type: 'bar',
                data: {
                    labels: flagTypes.map(t => t.replace('_', ' ').toUpperCase()),
                    datasets: [
                        { label: 'Unreviewed', backgroundColor: palette.danger, data: unreviewedData },
                        { label: 'Reviewed', backgroundColor: palette.secondary, data: reviewedData }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { 
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true }
                    },
                    plugins: { legend: { position: 'bottom' } }
                }
            });

            // 5A & 5B. Separate Comparison Charts by Program and by Section
            const renderComparisonChart = (canvasId, rawRows) => {
                const groups = [...new Set(rawRows.map(d => d.group_name))];
                const chartSubscales = [...new Set(rawRows.map(d => d.subscale_name))];
                const colors = [palette.primary, palette.accent, palette.secondary];

                const datasets = chartSubscales.map((subscale, index) => ({
                    label: subscale,
                    backgroundColor: colors[index % colors.length],
                    data: groups.map(g => {
                        const match = rawRows.find(d => d.group_name === g && d.subscale_name === subscale);
                        return match ? parseFloat(match.avg_score).toFixed(1) : 0;
                    })
                }));

                new Chart(document.getElementById(canvasId), {
                    type: 'bar',
                    data: {
                        labels: groups.length > 0 ? groups : ['No Data'],
                        datasets: rawRows.length > 0 ? datasets : []
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: { y: { beginAtZero: true } },
                        plugins: { legend: { position: 'bottom' } }
                    }
                });
            };

            renderComparisonChart('programComparisonChart', @json($programComparisonData));
            renderComparisonChart('sectionComparisonChart', @json($sectionComparisonData));
        });
    </script>
</x-staff-layout>
