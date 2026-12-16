<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the real UTeM MSWL5144 (Advanced Software Verification and Validation, 4 credits / 160 SLT)
 * stackable UMC case study from Document/Ref (Course Details .docx & Table 4 SIM Mapping .xlsx).
 */
class Mswl5144StackableUmcSeeder extends Seeder
{
    public function run(): void
    {
        $ftmk = DB::table('ptjs')->where('code', 'FTMK')->value('id');
        if (! $ftmk) {
            return;
        }

        $aina = DB::table('users')->where('email', 'aina.zulkifli@utem.example.test')->value('id')
            ?? DB::table('users')->orderBy('id')->value('id');
        $hakim = DB::table('users')->where('email', 'hakim.rahman@utem.example.test')->value('id') ?? $aina;

        // 1. Programme: MSWE - Master of Software Engineering (MQF Level 7)
        $progId = DB::table('programmes')->where('code', 'MSWE')->value('id');
        if (! $progId) {
            $progId = DB::table('programmes')->insertGetId([
                'code' => 'MSWE',
                'name' => 'Master of Software Engineering',
                'name_ms' => 'Sarjana Kejuruteraan Perisian',
                'mqf_level' => 7,
                'level_type' => 'postgraduate',
                'mode' => 'conventional',
                'accreditation_status' => 'accredited',
                'total_credits' => 40,
                'min_semesters' => 3,
                'max_semesters' => 6,
                'ptj_id' => $ftmk,
                'intake' => '2026/2027',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 2. Parent Course: MSWL5144 Advanced Software Verification and Validation (4 cr, 160 SLT)
        $clos = [
            'CLO1' => 'Evaluate core software testing foundations and analysis method across the Software Development Life Cycle (SDLC).',
            'CLO2' => 'Design and execute advanced test cases using automation frameworks, and AI-driven tools for complex software systems.',
            'CLO3' => 'Formulate validation strategies for Machine Learning models, security and ethical compliance.',
        ];
        $courseId = DB::table('parent_courses')->where('code', 'MSWL5144')->value('id');
        $coursePayload = [
            'programme_id' => $progId,
            'code' => 'MSWL5144',
            'name' => 'Advanced Software Verification and Validation',
            'name_ms' => 'Pengesahan dan Validasi Perisian Lanjutan',
            'credit' => 4,
            'slt_hours' => 160,
            'lecture_hours' => 42,
            'lab_hours' => 0,
            'clos' => implode(';', array_values($clos)),
            'synopsis_en' => 'Covers core testing foundations across the SDLC, black-box/white-box and risk-based test design, validation of AI/ML systems (oracle problem, metamorphic testing, XAI), and Generative AI for test design and automation.',
            'synopsis_ms' => 'Merangkumi asas pengujian perisian dalam SDLC, reka bentuk ujian kotak hitam/putih, pengesahan sistem AI/ML, dan kecerdasan buatan generatif untuk automasi pengujian.',
            'status' => 'active',
            'updated_at' => now(),
        ];
        if ($courseId) {
            DB::table('parent_courses')->where('id', $courseId)->update($coursePayload);
        } else {
            $courseId = DB::table('parent_courses')->insertGetId($coursePayload + ['created_at' => now()]);
        }

        if (Schema::hasTable('programme_versions') && Schema::hasTable('programme_course_placements')) {
            $progVerId = DB::table('programme_versions')
                ->where('programme_id', $progId)
                ->where('academic_session', '2026/2027')
                ->value('id');
            if (! $progVerId) {
                $progVerId = DB::table('programme_versions')->insertGetId([
                    'programme_id' => $progId,
                    'academic_session' => '2026/2027',
                    'version_label' => 'Session 2026/2027',
                    'total_credits' => 40,
                    'component_summary' => json_encode(['CORE' => 28, 'ELEC' => 12]),
                    'status' => 'active',
                    'effective_from' => now()->toDateString(),
                    'published_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            if (! DB::table('programme_course_placements')->where('programme_version_id', $progVerId)->where('parent_course_id', $courseId)->exists()) {
                DB::table('programme_course_placements')->insert([
                    'programme_version_id' => $progVerId,
                    'parent_course_id' => $courseId,
                    'year_no' => 1,
                    'semester_no' => 1,
                    'semester_type' => 'regular',
                    'sort_order' => 10,
                    'component_code' => 'CORE',
                    'requirement_type' => 'core',
                    'credits_override' => 4,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 3. Four Unbundled Micro-Credentials (each 40 SLT = 1.0 credit, total 160 SLT = 4.0 credits)
        $specs = [
            [
                'code' => 'MC-FTMK-ASVV1',
                'name_en' => 'Foundations of Testing',
                'name_ms' => 'Asas Pengujian Perisian',
                'tagline' => 'Understanding the fundamentals of quality and why requirements matter.',
                'clo_code' => 'CLO1',
                'mqf_cluster' => 'C1',
                'plo_code' => 'PLO1',
                'mlos' => [
                    'Analyze testing fundamentals and human behavioral factors within the Software Development Life Cycle (SDLC).',
                    'Implement testing strategies and manage stakeholder expectations.',
                ],
                'modules' => [
                    [1, 'Week 1: Fundamentals of Testing', 'Why testing is necessary; The 7 Testing Principles.', 10.0, [
                        ['lecture', 'Lecture video on fundamentals of testing (10 min + guided study)', 1.0],
                        ['e_learning', 'Study slides (20 slides): Fundamentals of Testing', 2.0],
                        ['project', 'Major practical activity preparation: SDLC & testing principles case analysis', 5.0],
                    ]],
                    [2, 'Week 2: Testing Throughout the SDLC', 'Relationships between development and testing; Component, Integration, System, Acceptance test levels.', 10.0, [
                        ['lecture', 'Lecture video on testing throughout the SDLC', 1.0],
                        ['e_learning', 'Study slides (20 slides): SDLC Test Levels', 2.0],
                        ['project', 'Major practical activity: Mapping test levels to SDLC phases', 5.0],
                    ]],
                    [3, 'Week 3: Static Testing and Stakeholders', 'Foundations of static testing; Identifying stakeholders and communication gaps.', 10.0, [
                        ['lecture', 'Lecture video on static testing and stakeholders', 1.0],
                        ['e_learning', 'Study slides (20 slides): Static Reviews & Stakeholders', 2.0],
                        ['project', 'Major practical activity: Static review & stakeholder matrix', 5.0],
                    ]],
                    [4, 'Week 4: Test Types and Human Needs', 'Functional, Non-functional, Confirmation Testing; Aligning test types with user personas.', 10.0, [
                        ['lecture', 'Lecture video on test types and human needs', 1.0],
                        ['e_learning', 'Study slides (20 slides): User Personas & Test Types', 2.0],
                        ['project', 'Major practical activity consolidation', 5.0],
                        ['self_learning', 'Self-reflection on quality and requirements traceability', 1.0],
                    ]],
                ],
                'assessments' => [
                    ['Case Study Report', 'case_study', 100, 'case_study_mark', 7.0, true],
                ],
            ],
            [
                'code' => 'MC-FTMK-ASVV2',
                'name_en' => 'Test Design and Techniques',
                'name_ms' => 'Reka Bentuk dan Teknik Pengujian',
                'tagline' => 'Applying numerical and analytical skills to solve quality problems.',
                'clo_code' => 'CLO2',
                'mqf_cluster' => 'C3A',
                'plo_code' => 'PLO3',
                'mlos' => [
                    'Design dynamic test cases using white-box and black-box techniques.',
                    'Construct test scripts within incident reporting.',
                ],
                'modules' => [
                    [1, 'Week 5: Black-Box Test Techniques', 'Equivalence Partitioning, Boundary Value Analysis, Decision Table and State Transition Testing.', 10.0, [
                        ['lecture', 'Lecture video on black-box test techniques', 1.0],
                        ['e_learning', 'Study slides (20 slides): Black-Box Design', 2.0],
                        ['project', 'Major practical activity: Equivalence partitioning & BVA specification', 5.0],
                    ]],
                    [2, 'Week 6: White-Box and Experience-Based Techniques', 'Statement & Decision coverage basics; Error Guessing and Exploratory Testing.', 10.0, [
                        ['lecture', 'Lecture video on white-box and experience-based techniques', 1.0],
                        ['e_learning', 'Study slides (20 slides): White-Box Coverage', 2.0],
                        ['project', 'Major practical activity: Branch coverage test suite design', 5.0],
                    ]],
                    [3, 'Week 7: Test Management and Prioritization', 'Test planning, estimation, and risk-based testing based on business value vs effort.', 10.0, [
                        ['lecture', 'Lecture video on test management and prioritization', 1.0],
                        ['e_learning', 'Study slides (20 slides): Risk-Based Prioritization', 2.0],
                        ['project', 'Major practical activity: Risk-based test plan & estimation', 5.0],
                    ]],
                    [4, 'Week 8: Tool Support and Incident Management', 'Classifying test tools and benefits/risks; Defect lifecycle from logging to closure.', 10.0, [
                        ['lecture', 'Lecture video on tool support and incident management', 1.0],
                        ['e_learning', 'Study slides (20 slides): Defect Lifecycle & Tools', 2.0],
                        ['project', 'Major practical activity: Test execution scripting & defect report', 5.0],
                        ['self_learning', 'Self-reflection on test technique trade-offs', 1.0],
                    ]],
                ],
                'assessments' => [
                    ['Practical Scripting Project', 'project', 100, 'scripting_project_mark', 7.0, true],
                ],
            ],
            [
                'code' => 'MC-FTMK-ASVV3',
                'name_en' => 'Testing AI Systems',
                'name_ms' => 'Pengujian Sistem Kecerdasan Buatan',
                'tagline' => 'Specialized strategies for non-deterministic and intelligent systems.',
                'clo_code' => 'CLO3',
                'mqf_cluster' => 'C2',
                'plo_code' => 'PLO2',
                'mlos' => [
                    'Apply AI testing principles to design test cases for machine learning systems.',
                    'Evaluate quality characteristics of AI/ML-based software including fairness, robustness and explainability.',
                ],
                'modules' => [
                    [1, 'Week 9: Testing Machine Learning Models', 'Characteristics of AI systems and the Oracle Problem; Accuracy, Precision, Recall, F1.', 12.0, [
                        ['lecture', 'Lecture video on foundations of AI & ML testing', 1.0],
                        ['e_learning', 'Study slides (20 slides): Oracle Problem & ML Metrics', 2.0],
                        ['practical', 'Guided simulation & lab: AI Classifier Behaviour Observation Lab', 6.0],
                        ['self_learning', 'Self-review ungraded quiz on ML testing foundations', 1.0],
                    ]],
                    [2, 'Week 10: Metamorphic Testing and Data Quality', 'Handling non-deterministic outputs with metamorphic relations; Bias, completeness, skewness.', 13.0, [
                        ['lecture', 'Lecture video on test design for ML models', 1.0],
                        ['e_learning', 'Study slides (20 slides): Metamorphic Relations & Data Quality', 2.0],
                        ['practical', 'Guided simulation & tutorial: Metamorphic test cases & dataset audit', 6.0],
                        ['self_learning', 'Self-review ungraded quiz on metamorphic testing', 1.0],
                    ]],
                    [3, 'Week 11: Safety, Ethics, and Adversarial Testing', 'Red Teaming for safety gaps and data leakage; Transparency, Interpretability, Explainability (XAI).', 15.0, [
                        ['lecture', 'Lecture video on quality characteristics of AI systems', 1.0],
                        ['e_learning', 'Study slides (20 slides): Fairness, Robustness & XAI', 2.0],
                        ['practical', 'Guided simulation & tutorial: Adversarial probing & XAI review', 6.0],
                        ['self_learning', 'Self-review ungraded quiz on AI ethics & safety', 1.0],
                    ]],
                ],
                'assessments' => [
                    ['AI Testing Quiz', 'quiz', 5, 'ai_quiz_mark', 2.0, false],
                    ['AI Testing Compliance Review', 'assignment', 95, 'ai_compliance_mark', 8.0, true],
                ],
            ],
            [
                'code' => 'MC-FTMK-ASVV4',
                'name_en' => 'Generative AI for Testing',
                'name_ms' => 'Kecerdasan Buatan Generatif untuk Pengujian',
                'tagline' => 'Using AI-assisted tools to improve requirements and testing efficiency.',
                'clo_code' => 'CLO3',
                'mqf_cluster' => 'C5',
                'plo_code' => 'PLO8',
                'mlos' => [
                    'Deploy Generative AI techniques to design intelligent test strategies and automated test generation pipelines.',
                    'Critically assess ethical, safety and governance considerations in GenAI-powered testing workflows.',
                ],
                'modules' => [
                    [1, 'Week 12: GenAI for Test Design and Documentation', 'Prompt Engineering for test cases and synthetic data; Transforming user stories with LLMs.', 13.0, [
                        ['lecture', 'Lecture video on GenAI fundamentals for testers', 1.0],
                        ['e_learning', 'Study slides (20 slides): LLM Test Case Synthesis', 2.0],
                        ['practical', 'Guided simulation & tutorial: Prompt engineering lab for test scenarios', 6.0],
                        ['self_learning', 'Self-review ungraded quiz on GenAI test design', 1.0],
                    ]],
                    [2, 'Week 13: AI-Powered Automation and Change Control', 'Generating and maintaining automated scripts with GenAI; Change traceability in AI workflows.', 13.0, [
                        ['lecture', 'Lecture video on prompt engineering & test generation', 1.0],
                        ['e_learning', 'Study slides (20 slides): AI Script Maintenance & Traceability', 2.0],
                        ['practical', 'Guided simulation & tutorial: Automated test pipeline generation', 6.0],
                        ['self_learning', 'Self-review ungraded quiz on AI-augmented traceability', 1.0],
                    ]],
                    [3, 'Week 14: Future Trends and Professional Skills', 'Future testing skills in an AI world; Ethics, safety, governance and interpersonal collaboration.', 14.0, [
                        ['lecture', 'Lecture video on ethics, safety & governance in GenAI testing', 1.0],
                        ['e_learning', 'Study slides (20 slides): GenAI Governance & Team Skills', 2.0],
                        ['practical', 'Guided simulation & tutorial: GenAI governance compliance audit', 6.0],
                        ['self_learning', 'Self-review ungraded quiz on GenAI governance', 1.0],
                    ]],
                ],
                'assessments' => [
                    ['GenAI Testing Quiz', 'quiz', 5, 'genai_quiz_mark', 2.0, false],
                    ['Final Assessment & AI Compliance Review', 'final_exam', 95, 'genai_final_mark', 8.0, true],
                ],
            ],
        ];

        $mcIds = [];
        foreach ($specs as $sp) {
            $mcIds[$sp['code']] = $this->upsertUnbundledMc($sp, $ftmk, $aina, $hakim, $courseId, $clos);
        }

        // 4. Published Stackable Pathway linking MC-FTMK-ASVV1..4 -> MSWL5144 (4.0 credits)
        $pwId = DB::table('pathways')->where('reference', 'PW-MSWE-ASVV')->value('id');
        if (! $pwId) {
            $pwId = DB::table('pathways')->insertGetId([
                'reference' => 'PW-MSWE-ASVV',
                'programme_id' => $progId,
                'version_no' => 1,
                'status' => 'published',
                'plos' => json_encode(['PLO1', 'PLO2', 'PLO3', 'PLO8']),
                'bok' => json_encode(['Software Testing Foundations', 'Test Design & Automation', 'AI & GenAI Verification']),
                'approval_ref' => 'Senate 11/2026',
                'approved_on' => now()->toDateString(),
                'approved_by' => $hakim,
                'published_at' => now(),
                'created_by' => $hakim,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('pathway_items')->where('pathway_id', $pwId)->delete();
        foreach ($mcIds as $mcCode => $mcId) {
            DB::table('pathway_items')->insert([
                'pathway_id' => $pwId,
                'micro_credential_id' => $mcId,
                'parent_course_id' => $courseId,
                'credits' => 1.0,
                'lo_equivalence' => 'high',
                'content_equivalence' => 'high',
                'preliminary' => 'suitable',
                'plo_map' => json_encode([['plo' => 'PLO1', 'contribution' => 'main']]),
                'bok_map' => json_encode(['Software Verification & Validation']),
                'note' => "Unbundled 1.0-credit UMC ($mcCode) stacking toward MSWL5144 (4 credits).",
            ]);
        }
    }

    private function upsertUnbundledMc(array $sp, int $ftmk, int $ownerId, int $deanId, int $courseId, array $clos): int
    {
        return DB::transaction(function () use ($sp, $ftmk, $ownerId, $deanId, $courseId, $clos) {
            $existingMc = DB::table('micro_credentials')->where('code', $sp['code'])->first();
            if ($existingMc) {
                $mcId = (int) $existingMc->id;
                $existingVer = DB::table('mc_versions')->where('micro_credential_id', $mcId)->orderByDesc('version_no')->first();
                if ($existingVer) {
                    return $mcId;
                }
            } else {
                $mcId = DB::table('micro_credentials')->insertGetId([
                    'code' => $sp['code'],
                    'category' => 'umc',
                    'category_status' => 'verified',
                    'origin' => 'unbundled',
                    'qv_planned' => false,
                    'ptj_id' => $ftmk,
                    'owner_id' => $ownerId,
                    'category_confirmed_by' => $deanId,
                    'category_confirmed_at' => now()->subDays(14),
                    'created_at' => now()->subDays(20),
                    'updated_at' => now(),
                ]);
            }

        $verId = DB::table('mc_versions')->insertGetId([
            'micro_credential_id' => $mcId,
            'version_no' => 1,
            'proposal_type' => 'new',
            'status' => 'approved',
            'name_en' => $sp['name_en'],
            'name_ms' => $sp['name_ms'],
            'discipline' => 'Software Engineering',
            'target_group' => 'Postgraduate learners and software quality engineers',
            'delivery_mode' => 'online',
            'delivery_language' => 'English',
            'offering_period' => '14 weeks cohort window',
            'need' => $sp['tagline'].' Unbundled from MSWL5144 Advanced Software Verification and Validation.',
            'evidence_types' => json_encode(['programme', 'industry']),
            'added_value' => 'Provides stackable modular credit (1.0 credit / 40 SLT) toward MSWE MSWL5144.',
            'planned_slt' => 40,
            'credit_sought' => true,
            'parent_course_id' => $courseId,
            'credit_model' => 'credit_based',
            'assessment_standard' => 'Minimum pass mark 50% per component.',
            'integrity_mechanism' => 'Authenticated SSO submission, originality verification, and proctored assessment audit.',
            'feedback_method' => 'End-of-module learner survey and continuous quality improvement (CQI) review.',
            'credential_types' => json_encode(['digital_credential', 'badge']),
            'achievement_level' => 'whole',
            'qv_status' => 'na',
            'proposed_credit' => 1.0,
            'proposed_mqf_level' => 7,
            'ip_confirmed' => true,
            'submitted_at' => now()->subDays(18),
            'updated_by' => $ownerId,
            'effective_date' => now()->subDays(7)->toDateString(),
            'f2f_physical_slt' => 0,
            'f2f_online_slt' => 0,
            'nf2f_slt' => 40,
            'odl_share_percent' => 100.0,
            'created_at' => now()->subDays(20),
            'updated_at' => now(),
        ]);

        // Course-level CLO mapped to MSWL5144 parent CLO + MQF 2.0 cluster
        $cloId = DB::table('learning_outcomes')->insertGetId([
            'mc_version_id' => $verId,
            'mc_module_id' => null,
            'code' => $sp['clo_code'],
            'outcome_level' => 'clo',
            'text_en' => $clos[$sp['clo_code']],
            'text_ms' => $clos[$sp['clo_code']],
            'sort_order' => 1,
            'parent_clo_code' => $sp['clo_code'],
            'plo_code' => $sp['plo_code'],
            'mqf_cluster' => $sp['mqf_cluster'],
            'teaching_method' => 'Online Lecture Videos, Guided Labs & Case Analysis',
        ]);

        $modIds = [];
        foreach ($sp['modules'] as [$seq, $title, $keyContent, $slt, $acts]) {
            $mId = DB::table('mc_modules')->insertGetId([
                'mc_version_id' => $verId,
                'seq' => $seq,
                'name_en' => $title,
                'name_ms' => $title,
                'key_content' => $keyContent,
                'slt_hours' => $slt,
                'is_assessment' => false,
                'separately_recognisable' => false,
                'f2f_physical_slt' => 0,
                'f2f_online_slt' => 0,
                'nf2f_slt' => $slt,
            ]);
            $modIds[] = $mId;

            if (Schema::hasTable('mc_module_activities')) {
                foreach ($acts as [$aType, $aDesc, $aHours]) {
                    DB::table('mc_module_activities')->insert([
                        'mc_module_id' => $mId,
                        'learning_outcome_id' => $cloId,
                        'name_en' => $aDesc,
                        'name_ms' => $aDesc,
                        'activity_type' => $aType,
                        'slt_hours' => $aHours,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // Attach MLOs to module 1 and assessments to final module
        $firstModId = $modIds[0] ?? null;
        $lastModId = $modIds[count($modIds) - 1] ?? null;
        $mloIds = [];
        foreach ($sp['mlos'] as $idx => $mloText) {
            $mloIds[] = DB::table('learning_outcomes')->insertGetId([
                'mc_version_id' => $verId,
                'mc_module_id' => $firstModId,
                'code' => 'MLO'.($idx + 1),
                'outcome_level' => 'mlo',
                'text_en' => $mloText,
                'text_ms' => $mloText,
                'sort_order' => 10 + $idx,
                'parent_clo_id' => $cloId,
                'parent_clo_code' => $sp['clo_code'],
                'plo_code' => $sp['plo_code'],
                'mqf_cluster' => $sp['mqf_cluster'],
                'teaching_method' => 'Guided Simulation & Practical Activities',
            ]);
        }

        foreach ($sp['assessments'] as [$aName, $aType, $weight, $csvKey, $aSlt, $isFinal]) {
            $compId = DB::table('assessment_components')->insertGetId([
                'mc_version_id' => $verId,
                'mc_module_id' => $lastModId,
                'name_en' => $aName,
                'assessment_type' => $aType,
                'weight_percent' => $weight,
                'csv_key' => $csvKey,
                'max_mark' => 100,
                'pass_mark' => 50,
                'slt_f2f_physical' => 0,
                'slt_f2f_online' => 0,
                'slt_nf2f' => $aSlt,
                'is_final' => $isFinal,
            ]);
            foreach ($mloIds as $mLoId) {
                DB::table('assessment_component_outcomes')->insert([
                    'assessment_component_id' => $compId,
                    'learning_outcome_id' => $mLoId,
                ]);
            }
        }

        foreach (array_keys(config('proposals.readiness', [])) as $item) {
            DB::table('proposal_readiness')->insert([
                'mc_version_id' => $verId,
                'item' => $item,
                'status' => 'yes',
                'note' => 'Verified for online ODL delivery.',
            ]);
        }

            return $mcId;
        });
    }
}
