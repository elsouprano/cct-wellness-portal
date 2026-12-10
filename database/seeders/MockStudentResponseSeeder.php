<?php

namespace Database\Seeders;

use App\Http\Controllers\Staff\AnalyticsController;
use App\Models\AcademicYear;
use App\Models\InventoryItemTiming;
use App\Models\InventoryResponse;
use App\Models\InventorySubmission;
use App\Models\Program;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\StudentInformationSheet;
use App\Models\User;
use App\Services\DashboardStatsService;
use App\Services\InventoryScoringService;
use App\Services\ResponseQualityAssessmentService;
use App\Support\StudentInformationSheetSchema;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MockStudentResponseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $academicYear = AcademicYear::where('is_current', true)->first();
        if (! $academicYear) {
            $academicYear = AcademicYear::firstOrCreate(['label' => '2026-2027'], ['is_current' => true]);
        }

        if (User::where('role', 'system_admin')->exists()) {
            $this->call([CorrelatedQuestionPairSeeder::class]);
        }

        $this->call([
            InterpretationRangeSeeder::class,
            FlagSettingSeeder::class,
        ]);

        $scoringService = app(InventoryScoringService::class);
        $qualityService = app(ResponseQualityAssessmentService::class);

        $programsByCode = Program::with('department')->get()->keyBy(fn ($p) => strtoupper((string) $p->code));
        $fallbackProgram = Program::with('department')->first();

        $profiles = [
            [
                'email' => 's1@cct.edu.ph',
                'first_name' => 'Student',
                'middle_initial' => 'F',
                'last_name' => 'One',
                'gender' => 'Male',
                'student_id' => '2024890122',
                'year_level' => '4th',
                'program_code' => 'BSCS',
                'section' => '4-1',
                'behavior' => 'passed_balanced',
                'item_pace_ms' => 4200,
                'nickname' => 'Stu',
                'org_member' => 'Yes',
                'org_name' => 'CCT Computer Society',
            ],
            [
                'email' => 'stud1113@citycollegeoftagaytay.edu.ph',
                'first_name' => 'Maria',
                'middle_initial' => 'W',
                'last_name' => 'Santos',
                'gender' => 'Female',
                'student_id' => '2024014427',
                'year_level' => '4th',
                'program_code' => 'BSHM',
                'section' => '4-1',
                'behavior' => 'passed_mild_dass',
                'item_pace_ms' => 3800,
                'nickname' => 'Ria',
                'org_member' => 'Before',
                'org_name' => 'Hospitality Guild',
            ],
            [
                'email' => 'jasmine.ilagan@citycollegeoftagaytay.edu.ph',
                'first_name' => 'Jasmine',
                'middle_initial' => 'J',
                'last_name' => 'Ilagan',
                'gender' => 'Female',
                'student_id' => '2024964707',
                'year_level' => '4th',
                'program_code' => 'BSIT',
                'section' => '4-2',
                'behavior' => 'passed_moderate_dass',
                'item_pace_ms' => 4500,
                'nickname' => 'Jas',
                'org_member' => 'Yes',
                'org_name' => 'IT Innovators Guild',
            ],
            [
                'email' => 's2@cct.edu.ph',
                'first_name' => 'Student',
                'middle_initial' => null,
                'last_name' => 'Two',
                'gender' => 'Female',
                'student_id' => '2024353271',
                'year_level' => '4th',
                'program_code' => 'BSPsych',
                'section' => '4-1',
                'behavior' => 'issue_speed',
                'item_pace_ms' => 450,
                'nickname' => 'Two',
                'org_member' => 'No',
                'org_name' => 'N/A',
            ],
            [
                'email' => 's3@cct.edu.ph',
                'first_name' => 'Student',
                'middle_initial' => null,
                'last_name' => 'Three',
                'gender' => 'Male',
                'student_id' => '2024877260',
                'year_level' => '4th',
                'program_code' => 'BSSW',
                'section' => '4-1',
                'behavior' => 'issue_straightlining',
                'item_pace_ms' => 3600,
                'nickname' => 'Three',
                'org_member' => 'No',
                'org_name' => 'N/A',
            ],
            [
                'email' => 's4@cct.edu.ph',
                'first_name' => 'Student',
                'middle_initial' => 'Q',
                'last_name' => 'Four',
                'gender' => 'Female',
                'student_id' => '2024885771',
                'year_level' => '4th',
                'program_code' => 'BSESS-FSM',
                'section' => '4-1',
                'behavior' => 'issue_contradiction',
                'item_pace_ms' => 4100,
                'nickname' => 'Four',
                'org_member' => 'Yes',
                'org_name' => 'Sports & Wellness Club',
            ],
            [
                'email' => 's5@cct.edu.ph',
                'first_name' => 'Student',
                'middle_initial' => 'D',
                'last_name' => 'Five',
                'gender' => 'Male',
                'student_id' => '2024177628',
                'year_level' => '4th',
                'program_code' => 'BSBA',
                'section' => '4-2',
                'behavior' => 'issue_combined',
                'item_pace_ms' => 500,
                'nickname' => 'Five',
                'org_member' => 'No',
                'org_name' => 'N/A',
            ],
            [
                'email' => 'juan.delacruz@citycollegeoftagaytay.edu.ph',
                'first_name' => 'Juan',
                'middle_initial' => 'M',
                'last_name' => 'Dela Cruz',
                'gender' => 'Male',
                'student_id' => '2026100101',
                'year_level' => '1st',
                'program_code' => 'BSIT',
                'section' => '1-1',
                'behavior' => 'passed_first_year_varied',
                'item_pace_ms' => 4000,
                'nickname' => 'Juan',
                'org_member' => 'Yes',
                'org_name' => 'CCT Freshmen Assembly',
            ],
            [
                'email' => 'lara.mendoza@citycollegeoftagaytay.edu.ph',
                'first_name' => 'Lara',
                'middle_initial' => 'C',
                'last_name' => 'Mendoza',
                'gender' => 'Female',
                'student_id' => '2026100102',
                'year_level' => '1st',
                'program_code' => 'BSPsych',
                'section' => '1-2',
                'behavior' => 'passed_moderate_dass',
                'item_pace_ms' => 4300,
                'nickname' => 'Lara',
                'org_member' => 'No',
                'org_name' => 'N/A',
            ],
            [
                'email' => 'angela.reyes@citycollegeoftagaytay.edu.ph',
                'first_name' => 'Angela',
                'middle_initial' => 'B',
                'last_name' => 'Reyes',
                'gender' => 'Female',
                'student_id' => '2025200201',
                'year_level' => '2nd',
                'program_code' => 'BSCS',
                'section' => '2-1',
                'behavior' => 'passed_balanced',
                'item_pace_ms' => 3900,
                'nickname' => 'Gela',
                'org_member' => 'Yes',
                'org_name' => 'CCT Coding Circle',
            ],
            [
                'email' => 'mark.villanueva@citycollegeoftagaytay.edu.ph',
                'first_name' => 'Mark',
                'middle_initial' => 'T',
                'last_name' => 'Villanueva',
                'gender' => 'Male',
                'student_id' => '2024300301',
                'year_level' => '3rd',
                'program_code' => 'BSBA',
                'section' => '3-1',
                'behavior' => 'passed_mild_dass',
                'item_pace_ms' => 4100,
                'nickname' => 'Mark',
                'org_member' => 'Before',
                'org_name' => 'Junior Marketing Association',
            ],
        ];

        $categoriesCache = [];

        foreach ($profiles as $studentIndex => $prof) {
            $program = $programsByCode->get(strtoupper($prof['program_code'])) ?? $fallbackProgram;
            $user = User::where('email', $prof['email'])->first();

            if (! $user) {
                $user = User::create([
                    'email' => $prof['email'],
                    'first_name' => $prof['first_name'],
                    'middle_initial' => $prof['middle_initial'],
                    'last_name' => $prof['last_name'],
                    'birthdate' => $this->birthdateForYearLevel($prof['year_level'], $studentIndex),
                    'gender' => $prof['gender'],
                    'student_id' => $prof['student_id'],
                    'year_level' => $prof['year_level'],
                    'year_level_confirmed' => true,
                    'department_id' => $program?->department_id,
                    'program_id' => $program?->id,
                    'program' => $program?->code ?? $prof['program_code'],
                    'section' => $prof['section'],
                    'contact_number' => '0917' . str_pad((string) (1000001 + $studentIndex), 7, '0', STR_PAD_LEFT),
                    'address_line1' => ($studentIndex + 10) . ' Aguinaldo Highway',
                    'city' => 'Tagaytay City',
                    'province' => 'Cavite',
                    'role' => 'student',
                    'is_paying_student' => false,
                    'is_active' => true,
                    'password' => Hash::make('password'),
                    'email_verified_at' => now(),
                ]);
            } else {
                $updates = [
                    'year_level_confirmed' => true,
                    'is_active' => true,
                ];
                if (empty($user->year_level)) {
                    $updates['year_level'] = $prof['year_level'];
                }
                if (empty($user->student_id)) {
                    $updates['student_id'] = $prof['student_id'];
                }
                if (empty($user->program_id) && $program) {
                    $updates['program_id'] = $program->id;
                    $updates['department_id'] = $program->department_id;
                    $updates['program'] = $program->code ?? $prof['program_code'];
                }
                if (empty($user->section)) {
                    $updates['section'] = $prof['section'];
                }
                $user->update($updates);
            }

            $yearLevel = $user->year_level ?: $prof['year_level'];

            if (! isset($categoriesCache[$yearLevel])) {
                $cats = QuestionCategory::where('academic_year_id', $academicYear->id)
                    ->forYearLevel($yearLevel, $academicYear->id)
                    ->with(['questionItems.subcategory', 'correlatedPairs', 'yearLevelAssignments'])
                    ->get()
                    ->sortBy(function ($cat) use ($yearLevel) {
                        $assignment = $cat->yearLevelAssignments->firstWhere('year_level', $yearLevel);

                        return $assignment?->display_order ?? $cat->display_order;
                    })
                    ->values();

                if ($cats->isEmpty()) {
                    $cats = QuestionCategory::where('academic_year_id', $academicYear->id)
                        ->with(['questionItems.subcategory', 'correlatedPairs'])
                        ->orderBy('display_order')
                        ->get();
                }

                $categoriesCache[$yearLevel] = $cats;
            }

            $categories = $categoriesCache[$yearLevel];
            if ($categories->isEmpty()) {
                continue;
            }

            $existing = InventorySubmission::where('user_id', $user->id)
                ->where('academic_year', $academicYear->label)
                ->first();

            if ($existing) {
                $existing->responses()->delete();
                $existing->timings()->delete();
                $existing->scores()->delete();
                $existing->flags()->delete();
                $existing->qualityAssessments()->delete();
                $existing->delete();
            }

            $totalItems = $categories->sum(fn ($c) => $c->questionItems->count());
            $totalDurationSeconds = max(20, (int) (($prof['item_pace_ms'] * max(1, $totalItems)) / 1000));
            $startedAt = now()->subHours($studentIndex + 2)->subSeconds($totalDurationSeconds + 30);
            $submittedAt = (clone $startedAt)->addSeconds($totalDurationSeconds);

            StudentInformationSheet::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'academic_year' => $academicYear->label,
                ],
                [
                    'data' => $this->buildStudentInfoSheetData($user, $prof, $studentIndex),
                    'completed_at' => $startedAt,
                ]
            );

            $submission = InventorySubmission::create([
                'user_id' => $user->id,
                'academic_year' => $academicYear->label,
                'started_at' => $startedAt,
                'submitted_at' => $submittedAt,
                'consent_given_at' => $startedAt,
                'consent_version' => '1.0',
                'signature_type' => 'typed',
                'signature_data' => trim("{$user->first_name} {$user->last_name}"),
                'signature_font' => 'Dancing Script',
            ]);

            $responsesData = [];
            $timingsData = [];

            foreach ($categories as $cat) {
                $catName = $cat->name;
                $items = $cat->questionItems->sortBy('item_number');

                foreach ($items as $item) {
                    $value = $this->determineResponseValue($prof['behavior'], $cat, $item, $studentIndex);
                    $offset = (($item->item_number * 37 + $studentIndex * 19) % 240) - 120;
                    $itemTiming = max(100, $prof['item_pace_ms'] + $offset);

                    $responsesData[] = [
                        'inventory_submission_id' => $submission->id,
                        'category' => $catName,
                        'item_number' => $item->item_number,
                        'response_value' => $value,
                        'question_prompt' => $item->prompt,
                        'prompt_is_reconstructed' => false,
                        'created_at' => $submittedAt,
                        'updated_at' => $submittedAt,
                    ];

                    $timingsData[] = [
                        'inventory_submission_id' => $submission->id,
                        'category' => $catName,
                        'item_number' => $item->item_number,
                        'time_spent_ms' => $itemTiming,
                        'created_at' => $submittedAt,
                        'updated_at' => $submittedAt,
                    ];
                }
            }

            foreach (array_chunk($responsesData, 200) as $chunk) {
                InventoryResponse::insert($chunk);
            }
            foreach (array_chunk($timingsData, 200) as $chunk) {
                InventoryItemTiming::insert($chunk);
            }

            $submission->load(['responses', 'timings', 'user']);

            $scoringService->computeScores($submission);
            $qualityService->assess($submission);
        }

        DashboardStatsService::clearCache($academicYear->label);
        AnalyticsController::clearCache();
    }

    protected function birthdateForYearLevel(string $yearLevel, int $offset): string
    {
        $baseYear = match ($yearLevel) {
            '1st' => 2008,
            '2nd' => 2007,
            '3rd' => 2006,
            default => 2005,
        };
        $month = str_pad((string) (($offset % 12) + 1), 2, '0', STR_PAD_LEFT);
        $day = str_pad((string) (($offset % 25) + 1), 2, '0', STR_PAD_LEFT);

        return "{$baseYear}-{$month}-{$day}";
    }

    protected function buildStudentInfoSheetData(User $user, array $prof, int $idx): array
    {
        $yearAdmitted = match ($user->year_level) {
            '1st' => '2026-2027',
            '2nd' => '2025-2026',
            '3rd' => '2024-2025',
            default => '2023-2024',
        };
        $shsYear = match ($user->year_level) {
            '1st' => '2026',
            '2nd' => '2025',
            '3rd' => '2024',
            default => '2023',
        };
        $elemYear = (string) ((int) $shsYear - 6);

        return StudentInformationSheetSchema::defaultsForUser($user, [
            'nickname' => $prof['nickname'],
            'sex' => $user->gender ?? $prof['gender'],
            'place_of_birth' => 'Tagaytay City, Cavite',
            'civil_status' => 'Single',
            'citizenship' => 'Filipino',
            'religion' => 'Roman Catholic',
            'type_of_student' => $user->year_level === '1st' ? 'New Student' : 'Old Student',
            'school_year_admitted' => $yearAdmitted,
            'phone' => preg_match('/^[0-9]{11}\z/', (string) $user->contact_number) ? $user->contact_number : '09171234567',
            'personal_email' => str_replace('@', '.personal@', $user->email),
            'school_email' => $user->email,
            'is_working_student' => $prof['behavior'] === 'passed_moderate_dass' ? 'Yes' : 'No',
            'employment_status' => $prof['behavior'] === 'passed_moderate_dass' ? 'Part-time' : 'N/A',
            'company_name' => $prof['behavior'] === 'passed_moderate_dass' ? 'Tagaytay Cafe Co.' : 'N/A',
            'company_address' => $prof['behavior'] === 'passed_moderate_dass' ? 'Kaybagal South, Tagaytay City' : 'N/A',
            'elementary_school' => 'Tagaytay Central Elementary School',
            'elementary_year_graduated' => $elemYear,
            'secondary_school' => 'Tagaytay City Science National High School',
            'secondary_year_graduated' => $shsYear,
            'attended_als' => 'No',
            'als_school' => 'N/A',
            'als_year_graduated' => 'N/A',
            'tertiary_school' => 'N/A',
            'tertiary_last_year_attended' => 'N/A',
            'course_choice' => 'First Choice',
            'special_status' => $prof['behavior'] === 'passed_first_year_varied' ? 'Person with Disability' : 'Not Applicable',
            'disability_type' => $prof['behavior'] === 'passed_first_year_varied' ? 'Disability Due to Chronic Illness' : 'Not Applicable',
            'hospitalized_before' => 'No',
            'hospitalization_cause' => 'N/A',
            'family_medical_conditions' => $prof['behavior'] === 'passed_moderate_dass' ? ['Hypertension'] : ['None that I know of.'],
            'smoking_frequency' => 'Never',
            'liquor_frequency' => $idx % 2 === 0 ? 'Never' : 'Seldom',
            'coffee_frequency' => 'Sometimes',
            'prohibited_drugs_frequency' => 'Never',
            'psych_consultation_before' => 'No',
            'psych_consultation_date' => 'N/A',
            'psych_consultation_reason' => 'N/A',
            'residence_nature' => $prof['behavior'] === 'passed_moderate_dass' ? 'Boarding house/Dormitory' : "Parents' house",
            'residence_ownership' => $prof['behavior'] === 'passed_moderate_dass' ? 'Rented' : 'Owned',
            'boarding_house_address' => $prof['behavior'] === 'passed_moderate_dass' ? 'Maitim 2nd East, Tagaytay City' : 'N/A',
            'family_setup' => $prof['behavior'] === 'passed_moderate_dass' ? 'Living with mother' : 'Living with both parents',
            'one_parent_reason' => $prof['behavior'] === 'passed_moderate_dass' ? 'Father is an OFW' : 'N/A',
            'living_with_relatives_relation' => 'N/A',
            'father_name' => 'Roberto ' . $user->last_name,
            'father_age' => '48',
            'father_contact' => '09181234567',
            'father_email' => 'father.' . $user->id . '@example.com',
            'father_education' => 'College Graduate',
            'father_occupation' => 'Technician',
            'mother_name' => 'Elena ' . $user->last_name,
            'mother_age' => '46',
            'mother_contact' => '09191234567',
            'mother_email' => 'mother.' . $user->id . '@example.com',
            'mother_education' => 'College Graduate',
            'mother_occupation' => 'Administrative Staff',
            'emergency_contact_name' => 'Elena ' . $user->last_name,
            'emergency_relationship' => 'Mother',
            'emergency_contact_number' => '09191234567',
            'emergency_email' => 'mother.' . $user->id . '@example.com',
            'emergency_address' => $user->address_line1 ?? 'Tagaytay City, Cavite',
            'siblings_names' => 'Marco ' . $user->last_name,
            'siblings_ages' => '16',
            'siblings_education_occupation' => 'Senior High School Student',
            'family_monthly_income' => 'PhP 20,001- 30,000',
            'interests_hobbies_skills' => 'Reading, Problem Solving, Community Activities',
            'awards_recognitions' => 'Dean’s Lister',
            'cct_org_member' => $prof['org_member'],
            'cct_org_name' => $prof['org_name'],
            'strengths_traits' => 'Adaptable, diligent, and cooperative in group work.',
            'traits_to_change' => 'Overthinking tight deadlines.',
            'personal_goals' => 'Graduate on time and gain meaningful industry experience.',
            'happiness_source' => 'Spending time with family and finishing projects cleanly.',
            'worries_difficulties' => $prof['behavior'] === 'passed_mild_dass' || $prof['behavior'] === 'passed_moderate_dass'
                ? 'Balancing thesis requirements and review schedules.'
                : 'Managing time effectively during exam weeks.',
            'college_success_plan' => 'Maintain consistent study habits and attend office hours.',
            'close_friend_name' => 'Carlos Ramos',
            'guidance_concerns' => ['Academics', 'Career'],
            'guidance_concerns_explanation' => 'Interested in career planning workshops and academic stress management.',
            'residence_google_maps_link' => 'N/A',
        ]);
    }

    /**
     * Determine realistic response values for all instrument types in 2026-2027.
     */
    protected function determineResponseValue(string $behavior, QuestionCategory $category, QuestionItem $item, int $studentIndex): string
    {
        $catSlug = str_replace(['-', ' '], '_', strtolower(trim($category->name)));
        $itemNumber = (int) $item->item_number;
        $rawOpts = ! empty($item->options) ? array_values($item->options) : array_values($category->default_options ?? []);
        $opts = array_map('strval', $rawOpts);

        $scaleMin = $category->scale_min ?? 0;
        $scaleMax = $category->scale_max ?? 3;

        // 1. Multi-select items (e.g., Skills Inventory Assessment)
        if ($item->allowsMultiple($category) && ! empty($opts)) {
            if ($behavior === 'issue_straightlining' || $behavior === 'issue_combined') {
                return $opts[0];
            }

            $pickCount = min(count($opts), 2 + (($itemNumber + $studentIndex) % 2));
            $picked = [];
            for ($k = 0; $k < $pickCount; $k++) {
                $candidate = $opts[($itemNumber + $studentIndex + $k) % count($opts)];
                if (! in_array($candidate, $picked, true)) {
                    $picked[] = $candidate;
                }
            }

            return implode(', ', $picked);
        }

        // 2. Coherent Student Profile & Demographics responses
        if ($catSlug === 'profile') {
            return $this->profileResponseValue($behavior, $itemNumber, $opts);
        }

        // 3. Rapid HEADSSS Assessment (Oo / Hindi / N/A)
        if ($catSlug === 'rapid_headsss' && ! empty($opts)) {
            if ($behavior === 'issue_straightlining') {
                return $opts[0];
            }
            if ($behavior === 'passed_moderate_dass' && in_array($itemNumber, [4, 7], true)) {
                return $opts[0]; // "Oo" on selective coping/stress items
            }

            return in_array('Hindi', $opts, true) ? 'Hindi' : ($opts[1] ?? $opts[0]);
        }

        // 4. SDQ (#31-37 follow-ups) & SFS (#87-88 employment N/A)
        if ($catSlug === 'sdq' && $itemNumber >= 31 && in_array('N/A', $opts, true) && $behavior !== 'issue_straightlining') {
            if ($itemNumber === 31 && $behavior === 'passed_first_year_varied') {
                return $opts[1] ?? $opts[0];
            }

            return 'N/A';
        }
        if ($catSlug === 'sfs' && in_array($itemNumber, [87, 88], true) && in_array('N/A', $opts, true)) {
            return 'N/A';
        }

        // 5. Numeric Rating Scales
        if ($category->scale_type === 'numeric_scale' || empty($opts)) {
            return $this->numericScaleValue($behavior, $catSlug, $itemNumber, $scaleMin, $scaleMax, $studentIndex);
        }

        // 6. Learning Style (avoid straightlining on position 0 for normal profiles)
        if ($catSlug === 'learning_style') {
            if ($behavior === 'issue_straightlining' || $behavior === 'issue_combined') {
                return $opts[0];
            }

            return $opts[($itemNumber + $studentIndex) % count($opts)];
        }

        // 7. General Multiple Choice (caq, sfs, sfq, audit, btq, career_interest, career_readiness, sdq 1..30)
        if ($behavior === 'issue_straightlining' || $behavior === 'issue_combined') {
            return $opts[0];
        }

        // Exclude "Others" placeholder unless explicitly testing custom text
        $nonOther = array_values(array_filter($opts, fn ($o) => ! str_starts_with(strtolower(trim($o)), 'other')));
        $pool = ! empty($nonOther) ? $nonOther : $opts;

        return $pool[($itemNumber + $studentIndex) % count($pool)];
    }

    protected function profileResponseValue(string $behavior, int $itemNumber, array $opts): string
    {
        $variedMap = [
            1 => 'Yes',
            2 => 'Others: Mild asthma',
            3 => 'No',
            4 => 'N/A',
            5 => 'No',
            6 => 'Yes',
            7 => 'No',
            8 => 'No',
            9 => 'No',
            10 => 'No',
            11 => 'N/A',
            12 => 'Yes',
            13 => '1-2 hours',
            14 => 'Mobile Legends',
            15 => 'Yes',
            16 => 'Academic / study group',
            17 => 'No',
            18 => 'N/A',
            19 => 'No',
            20 => 'Living with parents',
        ];

        $moderateMap = [
            1 => 'No',
            2 => 'N/A',
            3 => 'No',
            4 => 'N/A',
            5 => 'Yes',
            6 => 'No',
            7 => 'No',
            8 => 'No',
            9 => 'No',
            10 => 'Yes',
            11 => 'Isolated campus areas',
            12 => 'Yes',
            13 => 'Less than an hour',
            14 => 'Valorant',
            15 => 'Yes',
            16 => 'Hobby / interest club',
            17 => 'Yes, part-time',
            18 => 'Freelancing / Online work',
            19 => 'No',
            20 => 'Living in a dormitory / apartment / boarding house or similar accommodation',
        ];

        $balancedMap = [
            1 => 'No',
            2 => 'N/A',
            3 => 'No',
            4 => 'N/A',
            5 => 'No',
            6 => 'No',
            7 => 'No',
            8 => 'No',
            9 => 'No',
            10 => 'No',
            11 => 'N/A',
            12 => 'Yes',
            13 => '1-2 hours',
            14 => 'Mobile Legends',
            15 => 'No',
            16 => 'N/A',
            17 => 'No',
            18 => 'N/A',
            19 => 'No',
            20 => 'Living with parents',
        ];

        $map = match ($behavior) {
            'passed_first_year_varied' => $variedMap,
            'passed_moderate_dass' => $moderateMap,
            default => $balancedMap,
        };

        $target = $map[$itemNumber] ?? ($opts[0] ?? 'N/A');

        // Custom "Others: ..." value is stored as normalized free text
        if (str_starts_with($target, 'Others:')) {
            return $target;
        }

        if (empty($opts) || in_array($target, $opts, true)) {
            return $target;
        }

        return $opts[0];
    }

    protected function numericScaleValue(string $behavior, string $catSlug, int $itemNumber, int $min, int $max, int $studentIndex): string
    {
        if ($behavior === 'issue_straightlining') {
            return (string) $max;
        }

        if ($behavior === 'issue_combined') {
            return (string) ((int) ceil(($min + $max) / 2));
        }

        if ($behavior === 'issue_contradiction') {
            if ($catSlug === 'cat') {
                return match ($itemNumber) {
                    8, 13, 17, 19, 2, 11 => (string) $max, // Inverse pairs deliberately identical
                    default => (string) ($min + (($itemNumber + $studentIndex) % max(1, ($max - $min + 1)))),
                };
            }
            if ($catSlug === 'ars30') {
                return match ($itemNumber) {
                    1, 2, 3, 16 => (string) $max, // Inverse pairs deliberately identical
                    default => (string) ($min + (($itemNumber + $studentIndex) % max(1, ($max - $min + 1)))),
                };
            }
            if ($catSlug === 'erq') {
                return match ($itemNumber) {
                    2 => (string) $min,
                    6 => (string) $max, // Convergent pair deliberately opposite
                    default => (string) ($min + (($itemNumber + $studentIndex) % max(1, ($max - $min + 1)))),
                };
            }
        }

        // Consistent non-contradictory values on correlated pair instruments for all non-contradiction profiles
        if ($catSlug === 'cat') {
            return match ($itemNumber) {
                8 => (string) min($max, $min + 1), // low worry
                13 => (string) max($min, $max - 1), // liked college
                17 => (string) $min, // low depression
                19 => (string) max($min, $max - 1), // felt good
                2 => (string) min($max, $min + 2), // missed home slightly
                11 => (string) min($max, $max - 1), // liked independence
                default => (string) ($min + (($itemNumber + $studentIndex) % max(1, ($max - $min + 1)))),
            };
        }

        if ($catSlug === 'ars30') {
            return match ($itemNumber) {
                1 => (string) $min, // disagrees with rejecting feedback
                2 => (string) $max, // agrees with using feedback
                3 => (string) $min, // disagrees with giving up
                16 => (string) $max, // agrees with keeping trying
                default => (string) ($min + (($itemNumber + $studentIndex) % max(1, ($max - $min + 1)))),
            };
        }

        if ($catSlug === 'erq') {
            return match ($itemNumber) {
                2, 6 => (string) ((int) floor(($min + $max) / 2) + 1),
                default => (string) ($min + (($itemNumber + $studentIndex) % max(1, ($max - $min + 1)))),
            };
        }

        if (in_array($catSlug, ['dass21', 'dass_21'], true)) {
            if ($behavior === 'passed_mild_dass') {
                if (in_array($itemNumber, [1, 6, 8, 11, 12, 14, 18], true)) {
                    return (string) (1 + ($itemNumber % 2)); // Mild/Moderate stress
                }

                return (string) ($itemNumber % 2);
            }
            if ($behavior === 'passed_moderate_dass') {
                if (in_array($itemNumber, [2, 4, 7, 9, 15, 19, 20], true)) {
                    return (string) (1 + ($itemNumber % 2)); // Moderate anxiety
                }

                return (string) ($itemNumber % 2);
            }

            // Balanced / Speed / First Year: low varied values across subscales (0 or 1)
            return (string) (($itemNumber + $studentIndex) % 2);
        }

        $span = max(1, $max - $min + 1);

        return (string) ($min + (($itemNumber + $studentIndex) % $span));
    }
}
