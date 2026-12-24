<?php

namespace Tests\Feature;

use App\Models\ContributionSplit;
use App\Models\Course;
use App\Models\EvidenceFile;
use App\Models\FairnessScore;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\PeerRating;
use App\Models\PeerRound;
use App\Models\RatingFlag;
use App\Models\Task;
use App\Models\TaskHandover;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TimeLog;
use App\Models\User;
use App\Services\FairnessCalculator;
use App\Services\RatingIntegrityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FairnessSprint3Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->createSchema();
    }

    public function test_f17_ingests_isolation_forest_ml_flags_and_downweights_peer_score(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();

        $round = PeerRound::create([
            'course_id' => $course->id,
            'round_number' => 1,
            'title' => 'Sprint 3 ML Integrity Round',
            'opens_at' => '2026-12-01 00:00:00',
            'closes_at' => '2026-12-30 23:59:59',
            'status' => PeerRound::STATUS_OPEN,
        ]);

        // Honest Rater 1 scores Student 2 at 3.00/5; Anomalous Rater 0 scores Student 2 at 5.00/5
        PeerRating::create([
            'round_id' => $round->id,
            'rater_id' => $students[1]->id,
            'ratee_id' => $students[2]->id,
            'effort' => 3, 'reliability' => 3, 'communication' => 3, 'quality' => 3,
            'submitted_at' => '2026-12-20 10:00:00',
        ]);
        PeerRating::create([
            'round_id' => $round->id,
            'rater_id' => $students[0]->id,
            'ratee_id' => $students[2]->id,
            'effort' => 5, 'reliability' => 5, 'communication' => 5, 'quality' => 5,
            'submitted_at' => '2026-12-20 10:05:00',
        ]);

        // Mock Python FastAPI IsolationForest response flagging Rater 0 with ml_anomaly (high -> 0.25x)
        $service = new RatingIntegrityService('http://127.0.0.1:8002', function () use ($round, $students) {
            return [
                'ok' => true,
                'status' => 200,
                'body' => json_encode([
                    'round_id' => $round->id,
                    'engine' => 'python_fastapi_isolation_forest',
                    'ml_model' => 'scikit-learn IsolationForest',
                    'flags' => [
                        [
                            'round_id' => $round->id,
                            'rater_id' => $students[0]->id,
                            'flag_type' => RatingFlag::TYPE_ML_ANOMALY,
                            'anomaly_score' => 0.9125,
                            'severity' => RatingFlag::SEVERITY_HIGH,
                            'flag_details' => [
                                'model' => 'IsolationForest',
                                'features' => [
                                    'score_variance' => 0.0,
                                    'rater_mean' => 5.0,
                                    'team_mean_deviation' => 2.0,
                                    'reciprocal_gap' => 0.0,
                                ],
                                'reason' => 'Scikit-learn IsolationForest flagged rater (anomaly score 0.91).',
                            ],
                        ],
                    ],
                ]),
                'error' => null,
            ];
        });

        $scanResult = $service->analyzeRound($round, $course->instructor_id);
        $this->assertSame('python_service', $scanResult['source']);
        $this->assertSame('python_fastapi_isolation_forest', $scanResult['engine']);
        $this->assertDatabaseHas('rating_flags', [
            'round_id' => $round->id,
            'rater_id' => $students[0]->id,
            'flag_type' => RatingFlag::TYPE_ML_ANOMALY,
            'severity' => RatingFlag::SEVERITY_HIGH,
        ]);

        // Verify FairnessCalculator down-weights Rater 0 (0.25x) vs Rater 1 (1.00x)
        // Adjusted mean = (3.0*1.0 + 5.0*0.25) / 1.25 = 3.40/5 => 68.00/100 (instead of raw 4.00/5 => 80.00/100)
        $calculator = new FairnessCalculator();
        $rows = $calculator->calculateForTeam($team, true);
        $rowByUser = [];
        foreach ($rows as $r) {
            $rowByUser[$r['user_id']] = $r;
        }

        $s2Row = $rowByUser[$students[2]->id];
        $this->assertSame(80.0, (float) $s2Row['components_breakdown']['raw_metrics']['raw_peer_score_100']);
        $this->assertSame(68.0, (float) $s2Row['peer_score']);
        $this->assertSame(1, (int) $s2Row['components_breakdown']['raw_metrics']['flagged_ratings_count']);
    }

    public function test_f18_computes_all_five_factors_splits_handovers_evidence_and_plausibility_deduction(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();
        [$alice, $bob, $carol] = $students;

        // 1. Tasks (F6/F7 verified, F9 confirmed split, F10 handover, + unverified excluded)
        $verifiedTaskAlice = Task::create([
            'team_id' => $team->id,
            'assignee_id' => $alice->id,
            'title' => 'Core API',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => $bob->id,
            'verified_at' => '2026-12-18 12:00:00',
        ]);

        // Unverified task must earn ZERO verified credit
        Task::create([
            'team_id' => $team->id,
            'assignee_id' => $carol->id,
            'title' => 'Pending UI Draft',
            'difficulty_weight' => 5,
            'status' => Task::STATUS_IN_PROGRESS,
        ]);

        // F9 Confirmed Shared-Task Split (wt=4 -> 50% Alice = 2.0, 50% Bob = 2.0)
        $splitTask = Task::create([
            'team_id' => $team->id,
            'assignee_id' => $alice->id,
            'title' => 'Joint Integration',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => $carol->id,
            'verified_at' => '2026-12-19 12:00:00',
        ]);
        ContributionSplit::create([
            'task_id' => $splitTask->id,
            'user_id' => $alice->id,
            'declared_percent' => 50,
            'status' => ContributionSplit::STATUS_CONFIRMED,
            'confirmed_by' => $bob->id,
            'confirmed_at' => '2026-12-19 11:00:00',
        ]);
        ContributionSplit::create([
            'task_id' => $splitTask->id,
            'user_id' => $bob->id,
            'declared_percent' => 50,
            'status' => ContributionSplit::STATUS_CONFIRMED,
            'confirmed_by' => $alice->id,
            'confirmed_at' => '2026-12-19 11:05:00',
        ]);

        // F10 Handover (wt=4 -> Bob completes 25% [1.0] then hands over to Carol [3.0])
        $handoverTask = Task::create([
            'team_id' => $team->id,
            'assignee_id' => $carol->id,
            'title' => 'Deployment Script',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => $alice->id,
            'verified_at' => '2026-12-20 12:00:00',
        ]);
        TaskHandover::create([
            'task_id' => $handoverTask->id,
            'from_user_id' => $bob->id,
            'to_user_id' => $carol->id,
            'percent_done' => 25,
            'handover_note' => 'Docker setup complete',
            'created_at' => '2026-12-19 09:00:00',
        ]);
        // Verified task weights summary: Alice = 6.0, Bob = 3.0, Carol = 3.0

        // 2. Evidence (F11 valid vs altered)
        EvidenceFile::create([
            'task_id' => $verifiedTaskAlice->id,
            'uploader_id' => $alice->id,
            'file_name' => 'api_v1.pdf',
            'file_path' => 'seed/api_v1.pdf',
            'file_size_bytes' => 1024,
            'mime_type' => 'application/pdf',
            'version' => 1,
            'sha256_hash' => hash('sha256', 'valid1'),
            'is_altered' => false,
        ]);
        EvidenceFile::create([
            'task_id' => $splitTask->id,
            'uploader_id' => $bob->id,
            'file_name' => 'tampered.zip',
            'file_path' => 'seed/tampered.zip',
            'file_size_bytes' => 2048,
            'mime_type' => 'application/zip',
            'version' => 1,
            'sha256_hash' => hash('sha256', 'bad'),
            'is_altered' => true,
        ]);

        // 3. Time Logs (F12 approved hours + plausibility_flag deduction)
        TimeLog::create([
            'user_id' => $alice->id,
            'task_id' => $verifiedTaskAlice->id,
            'start_time' => '2026-12-18 10:00:00',
            'end_time' => '2026-12-18 12:00:00',
            'duration_minutes' => 120,
            'status' => 'approved',
            'plausibility_flag' => false,
        ]);
        TimeLog::create([
            'user_id' => $bob->id,
            'task_id' => $splitTask->id,
            'start_time' => '2026-12-18 14:00:00',
            'end_time' => '2026-12-18 16:00:00',
            'duration_minutes' => 120,
            'status' => 'approved',
            'plausibility_flag' => true,
            'plausibility_reason' => 'Suspicious burst entry',
        ]);
        TimeLog::create([
            'user_id' => $carol->id,
            'task_id' => $handoverTask->id,
            'start_time' => '2026-12-19 10:00:00',
            'end_time' => '2026-12-19 12:00:00',
            'duration_minutes' => 120,
            'status' => 'pending',
            'plausibility_flag' => false,
        ]);

        // 4. Meetings (F13)
        $m1 = Meeting::create([
            'team_id' => $team->id,
            'title' => 'Kickoff',
            'agenda' => 'Plan',
            'check_in_code' => 'AAA111',
            'code_expires_at' => '2026-12-30 12:00:00',
            'starts_at' => '2026-12-10 10:00:00',
        ]);
        $m2 = Meeting::create([
            'team_id' => $team->id,
            'title' => 'Review',
            'agenda' => 'Demo',
            'check_in_code' => 'BBB222',
            'code_expires_at' => '2026-12-30 12:00:00',
            'starts_at' => '2026-12-15 10:00:00',
        ]);
        MeetingAttendance::create(['meeting_id' => $m1->id, 'user_id' => $alice->id, 'check_in_time' => '2026-12-10 10:02:00', 'status' => 'present']);
        MeetingAttendance::create(['meeting_id' => $m2->id, 'user_id' => $alice->id, 'check_in_time' => '2026-12-15 10:02:00', 'status' => 'present']);
        MeetingAttendance::create(['meeting_id' => $m1->id, 'user_id' => $bob->id, 'check_in_time' => '2026-12-10 10:05:00', 'status' => 'present']);

        $calculator = new FairnessCalculator();
        $results = $calculator->calculateForTeam($team, true);

        $this->assertCount(3, $results);
        $this->assertSame(3, FairnessScore::where('team_id', $team->id)->count());

        $byUid = [];
        foreach ($results as $r) {
            $byUid[$r['user_id']] = $r;
        }

        // Verify F9+F10 allocation weights
        $this->assertSame(6.0, (float) $byUid[$alice->id]['components_breakdown']['raw_metrics']['verified_task_weight']);
        $this->assertSame(3.0, (float) $byUid[$bob->id]['components_breakdown']['raw_metrics']['verified_task_weight']);
        $this->assertSame(3.0, (float) $byUid[$carol->id]['components_breakdown']['raw_metrics']['verified_task_weight']);

        // Verify F11: Alice has 1 valid evidence -> 100.0, Bob's altered evidence ignored -> 0.0
        $this->assertSame(100.0, (float) $byUid[$alice->id]['evidence_score']);
        $this->assertSame(0.0, (float) $byUid[$bob->id]['evidence_score']);
        $this->assertSame(1, (int) $byUid[$bob->id]['components_breakdown']['raw_metrics']['altered_evidence_count']);

        // Verify F12: Carol pending log excluded -> 0.0 hours; Bob gets 5.0 plausibility penalty
        $this->assertSame(0.0, (float) $byUid[$carol->id]['hours_score']);
        $this->assertSame(5.0, (float) $byUid[$bob->id]['plausibility_deduction']);
        $this->assertSame(0.0, (float) $byUid[$alice->id]['plausibility_deduction']);

        // Verify F13 attendance percentages
        $this->assertSame(100.0, (float) $byUid[$alice->id]['attendance_score']);
        $this->assertSame(50.0, (float) $byUid[$bob->id]['attendance_score']);
        $this->assertSame(0.0, (float) $byUid[$carol->id]['attendance_score']);

        // Alice must rank cleanly above Bob & Carol and be stored in DB
        $this->assertGreaterThan($byUid[$bob->id]['total_fairness_score'], $byUid[$alice->id]['total_fairness_score']);
        $this->assertDatabaseHas('fairness_scores', [
            'team_id' => $team->id,
            'user_id' => $alice->id,
            'total_fairness_score' => $byUid[$alice->id]['total_fairness_score'],
        ]);
    }

    public function test_what_if_simulation_does_not_alter_stored_scores_or_course_weights(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();
        [$alice, $bob] = $students;

        Task::create([
            'team_id' => $team->id,
            'assignee_id' => $alice->id,
            'title' => 'Heavy Architecture',
            'difficulty_weight' => 5,
            'status' => Task::STATUS_DONE,
            'verified_by' => $bob->id,
            'verified_at' => '2026-12-20 10:00:00',
        ]);

        // Initial baseline calculation with default 30/30/15/15/10 weights
        $calculator = new FairnessCalculator();
        $baseline = $calculator->calculateForTeam($team, true);
        $aliceBase = null;
        foreach ($baseline as $row) {
            if ($row['user_id'] === $alice->id) {
                $aliceBase = (float) $row['total_fairness_score'];
            }
        }
        $this->assertSame(30.0, $aliceBase);

        $instructor = User::find($course->instructor_id);
        $this->withSession(['active_user_id' => $instructor->id]);

        // Submit What-If Simulation shifting task weight from 30% -> 80%
        $response = $this->post('/fairness/simulate', [
            'team_id' => $team->id,
            'w_tasks' => 80,
            'w_peer_rating' => 5,
            'w_hours' => 5,
            'w_evidence' => 5,
            'w_attendance' => 5,
        ]);

        $response->assertStatus(200);
        $response->assertSee('What-If Simulation Preview Active');
        $response->assertSee('80.00'); // Alice simulated score jumps 30.00 -> 80.00

        // CRITICAL INVARIANT: Stored fairness_scores row and Course weights MUST remain untouched!
        $storedAlice = FairnessScore::where('team_id', $team->id)
            ->where('user_id', $alice->id)
            ->first();
        $this->assertNotNull($storedAlice);
        $this->assertSame(30.0, (float) $storedAlice->total_fairness_score);

        $freshCourse = Course::find($course->id);
        $this->assertSame(30, (int) $freshCourse->formula_weights['tasks']);
    }

    public function test_seed_demo_populates_contrasting_simulation_data_and_is_idempotent(): void
    {
        [$course, $team] = $this->seedThreeMemberTeam();
        $instructor = User::find($course->instructor_id);
        $this->withSession(['active_user_id' => $instructor->id]);

        $resp1 = $this->post('/fairness/seed-demo', ['team_id' => $team->id]);
        $resp1->assertSessionHas('success');

        $this->assertGreaterThanOrEqual(3, FairnessScore::where('team_id', $team->id)->count());
        $this->assertGreaterThanOrEqual(1, ContributionSplit::count());
        $this->assertGreaterThanOrEqual(1, TaskHandover::count());
        $this->assertGreaterThanOrEqual(4, EvidenceFile::count());
        $this->assertGreaterThanOrEqual(1, TimeLog::where('plausibility_flag', true)->count());
        $this->assertGreaterThanOrEqual(1, RatingFlag::count());

        $taskCountAfterFirst = Task::where('team_id', $team->id)->count();
        // Second click must not duplicate seeded rows
        $resp2 = $this->post('/fairness/seed-demo', ['team_id' => $team->id]);
        $resp2->assertSessionHas('success');
        $this->assertSame($taskCountAfterFirst, Task::where('team_id', $team->id)->count());
    }

    public function test_what_if_rejects_invalid_sum_and_restricts_permanent_save_to_instructor(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();
        $instructor = User::find($course->instructor_id);

        // 1. Invalid weights sum (90 != 100) rejected
        $this->withSession(['active_user_id' => $instructor->id]);
        $badResp = $this->post('/fairness/simulate', [
            'team_id' => $team->id,
            'w_tasks' => 50,
            'w_peer_rating' => 10,
            'w_hours' => 10,
            'w_evidence' => 10,
            'w_attendance' => 10,
        ]);
        $badResp->assertSessionHasErrors('weights');

        // 2. Student cannot permanently apply course weights
        $this->withSession(['active_user_id' => $students[0]->id]);
        $studentApply = $this->post('/fairness/apply-weights', [
            'team_id' => $team->id,
            'w_tasks' => 60,
            'w_peer_rating' => 15,
            'w_hours' => 10,
            'w_evidence' => 10,
            'w_attendance' => 5,
        ]);
        $studentApply->assertSessionHas('error');
        $this->assertSame(30, (int) Course::find($course->id)->formula_weights['tasks']);

        // 3. Instructor CAN permanently save new weights and trigger audit log + recalculation
        $this->withSession(['active_user_id' => $instructor->id]);
        $instApply = $this->post('/fairness/apply-weights', [
            'team_id' => $team->id,
            'w_tasks' => 60,
            'w_peer_rating' => 15,
            'w_hours' => 10,
            'w_evidence' => 10,
            'w_attendance' => 5,
        ]);
        $instApply->assertSessionHas('success');
        $this->assertSame(60, (int) Course::find($course->id)->formula_weights['tasks']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'weights_updated',
            'entity_type' => 'Course',
            'entity_id' => $course->id,
        ]);
    }

    /**
     * @return array{0: Course, 1: Team, 2: array<int, User>}
     */
    private function seedThreeMemberTeam(): array
    {
        $instructor = User::create([
            'name' => 'Dr. Sarah',
            'email' => 'sarah@test.edu',
            'password' => bcrypt('secret'),
            'role' => 'instructor',
        ]);

        $students = [];
        foreach (['Alice', 'Bob', 'Carol'] as $idx => $name) {
            $students[] = User::create([
                'name' => $name,
                'email' => strtolower($name) . $idx . '@test.edu',
                'password' => bcrypt('secret'),
                'role' => 'student',
            ]);
        }

        $course = Course::create([
            'instructor_id' => $instructor->id,
            'code' => 'CSE470',
            'title' => 'Software Engineering',
            'team_size_min' => 3,
            'team_size_max' => 5,
            'evaluation_rounds_count' => 2,
            'formula_weights' => ['tasks' => 30, 'peer_rating' => 30, 'hours' => 15, 'evidence' => 15, 'attendance' => 10],
            'is_active' => true,
        ]);

        $team = Team::create([
            'course_id' => $course->id,
            'name' => 'Team Alpha',
            'invite_code' => 'ALPHA1',
            'leader_id' => $students[0]->id,
            'locked' => false,
        ]);

        foreach ($students as $student) {
            TeamMember::create([
                'team_id' => $team->id,
                'user_id' => $student->id,
                'role_title' => 'Member',
                'joined_at' => '2026-12-01 09:00:00',
            ]);
        }

        return [$course, $team, $students];
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('student');
            $t->json('skills')->nullable();
            $t->json('availability')->nullable();
            $t->timestamps();
        });

        Schema::create('courses', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('instructor_id');
            $t->string('code');
            $t->string('title');
            $t->text('description')->nullable();
            $t->integer('team_size_min')->default(3);
            $t->integer('team_size_max')->default(5);
            $t->integer('evaluation_rounds_count')->default(2);
            $t->json('formula_weights');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('teams', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('course_id');
            $t->string('name');
            $t->string('invite_code');
            $t->foreignId('leader_id')->nullable();
            $t->boolean('locked')->default(false);
            $t->dateTime('locked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('team_members', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('team_id');
            $t->foreignId('user_id');
            $t->string('role_title')->nullable();
            $t->dateTime('joined_at')->nullable();
            $t->dateTime('left_at')->nullable();
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('team_id');
            $t->unsignedBigInteger('milestone_id')->nullable();
            $t->foreignId('assignee_id')->nullable();
            $t->string('title');
            $t->text('description')->nullable();
            $t->integer('difficulty_weight')->default(3);
            $t->string('status')->default('to_do');
            $t->dateTime('due_date')->nullable();
            $t->foreignId('verified_by')->nullable();
            $t->dateTime('verified_at')->nullable();
            $t->text('return_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('contribution_splits', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('task_id');
            $t->foreignId('user_id');
            $t->decimal('declared_percent', 5, 2);
            $t->string('status')->default('pending');
            $t->foreignId('confirmed_by')->nullable();
            $t->dateTime('confirmed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('task_handovers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('task_id');
            $t->foreignId('from_user_id');
            $t->foreignId('to_user_id');
            $t->decimal('percent_done', 5, 2);
            $t->text('handover_note')->nullable();
            $t->dateTime('created_at')->nullable();
        });

        Schema::create('evidence_files', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('task_id');
            $t->foreignId('uploader_id');
            $t->string('file_name');
            $t->string('file_path');
            $t->unsignedBigInteger('file_size_bytes')->default(0);
            $t->string('mime_type')->nullable();
            $t->integer('version')->default(1);
            $t->string('sha256_hash')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_altered')->default(false);
            $t->timestamps();
        });

        Schema::create('time_logs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id');
            $t->foreignId('task_id')->nullable();
            $t->dateTime('start_time');
            $t->dateTime('end_time');
            $t->integer('duration_minutes');
            $t->text('description')->nullable();
            $t->boolean('has_evidence')->default(false);
            $t->string('status')->default('pending');
            $t->foreignId('approved_by')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->boolean('plausibility_flag')->default(false);
            $t->string('plausibility_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('meetings', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('team_id');
            $t->string('title');
            $t->text('agenda');
            $t->text('minutes')->nullable();
            $t->string('check_in_code')->nullable();
            $t->dateTime('code_expires_at')->nullable();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at')->nullable();
            $t->timestamps();
        });

        Schema::create('meeting_attendances', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('meeting_id');
            $t->foreignId('user_id');
            $t->dateTime('check_in_time')->nullable();
            $t->string('status')->default('present');
            $t->timestamps();
        });

        Schema::create('peer_rounds', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('course_id');
            $t->integer('round_number')->default(1);
            $t->string('title');
            $t->dateTime('opens_at');
            $t->dateTime('closes_at');
            $t->string('status')->default('open');
            $t->timestamps();
        });

        Schema::create('peer_ratings', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('round_id');
            $t->foreignId('rater_id');
            $t->foreignId('ratee_id');
            $t->integer('effort');
            $t->integer('reliability');
            $t->integer('communication');
            $t->integer('quality');
            $t->text('comments')->nullable();
            $t->dateTime('submitted_at');
            $t->timestamps();
        });

        Schema::create('rating_flags', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('round_id');
            $t->foreignId('rater_id');
            $t->string('flag_type');
            $t->decimal('anomaly_score', 6, 4)->nullable();
            $t->string('severity')->default('medium');
            $t->json('flag_details')->nullable();
            $t->boolean('is_reviewed')->default(false);
            $t->foreignId('reviewed_by')->nullable();
            $t->dateTime('reviewed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('fairness_scores', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id');
            $t->foreignId('team_id');
            $t->decimal('task_score', 5, 2)->default(0);
            $t->decimal('peer_score', 5, 2)->default(0);
            $t->decimal('hours_score', 5, 2)->default(0);
            $t->decimal('evidence_score', 5, 2)->default(0);
            $t->decimal('attendance_score', 5, 2)->default(0);
            $t->decimal('plausibility_deduction', 5, 2)->default(0);
            $t->json('components_breakdown');
            $t->decimal('total_fairness_score', 5, 2)->default(0);
            $t->dateTime('computed_at');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('actor_id')->nullable();
            $t->string('action');
            $t->string('entity_type');
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();
        });
    }
}
