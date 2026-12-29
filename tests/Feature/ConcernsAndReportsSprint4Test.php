<?php

namespace Tests\Feature;

use App\Models\Concern;
use App\Models\Course;
use App\Models\GradeSuggestion;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\GradeSuggestionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConcernsAndReportsSprint4Test extends TestCase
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

    public function test_f20_grade_suggestion_rejects_override_without_reason_and_saves_valid_override(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();
        [$alice, $bob] = $students;

        Task::create([
            'team_id' => $team->id,
            'assignee_id' => $alice->id,
            'title' => 'Verified Task',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => $bob->id,
            'verified_at' => '2026-12-25 10:00:00',
        ]);

        $gradeService = new GradeSuggestionService();
        $rows = $gradeService->syncForTeam($team, $course->instructor_id);
        $this->assertCount(3, $rows);

        $aliceSuggestion = GradeSuggestion::where('team_id', $team->id)
            ->where('user_id', $alice->id)
            ->first();
        $this->assertNotNull($aliceSuggestion);
        $originalSuggested = (float) $aliceSuggestion->suggested_factor;

        // Student cannot override grade factors
        $this->withSession(['active_user_id' => $alice->id]);
        $studentPost = $this->post('/reports/grade-suggestions/' . $aliceSuggestion->id, [
            'final_factor' => 1.15,
            'override_reason' => 'Trying self-boost',
        ]);
        $studentPost->assertSessionHas('error');
        $this->assertFalse((bool) GradeSuggestion::find($aliceSuggestion->id)->is_overridden);

        // Instructor override WITHOUT written reason MUST be rejected
        $this->withSession(['active_user_id' => $course->instructor_id]);
        $missingReasonResp = $this->post('/reports/grade-suggestions/' . $aliceSuggestion->id, [
            'final_factor' => 1.14,
            'override_reason' => '   ',
        ]);
        $missingReasonResp->assertSessionHasErrors('override_reason');
        $unchanged = GradeSuggestion::find($aliceSuggestion->id);
        $this->assertSame($originalSuggested, (float) $unchanged->final_factor);
        $this->assertFalse((bool) $unchanged->is_overridden);

        // Instructor override WITH valid reason succeeds & logs to audit_logs
        $validResp = $this->post('/reports/grade-suggestions/' . $aliceSuggestion->id, [
            'final_factor' => 1.12,
            'override_reason' => 'Led critical architecture fixes verified in sprint defense.',
        ]);
        $validResp->assertSessionHas('success');

        $updated = GradeSuggestion::find($aliceSuggestion->id);
        $this->assertSame(1.12, (float) $updated->final_factor);
        $this->assertTrue((bool) $updated->is_overridden);
        $this->assertSame('Led critical architecture fixes verified in sprint defense.', $updated->override_reason);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'grade_factor_overridden',
            'entity_type' => 'GradeSuggestion',
            'entity_id' => $aliceSuggestion->id,
        ]);
    }

    public function test_f19_concerns_strict_privacy_between_students_and_instructor_response(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();
        [$alice, $bob] = $students;

        // Alice submits confidential concern
        $this->withSession(['active_user_id' => $alice->id]);
        $submitResp = $this->post('/concerns', [
            'team_id' => $team->id,
            'subject' => 'Secret Teammate Conflict',
            'message' => 'Confidential note: uncredited rework on module X.',
        ]);
        $submitResp->assertSessionHas('success');

        $concern = Concern::where('user_id', $alice->id)->first();
        $this->assertNotNull($concern);
        $this->assertSame(Concern::STATUS_PENDING, $concern->status);

        // Teammate Bob MUST NEVER see Alice's concern
        $this->withSession(['active_user_id' => $bob->id]);
        $bobView = $this->get('/concerns');
        $bobView->assertStatus(200);
        $bobView->assertDontSee('Secret Teammate Conflict');
        $bobView->assertDontSee('Confidential note: uncredited rework');

        // Bob cannot respond to concerns
        $bobRespond = $this->post('/concerns/' . $concern->id . '/respond', [
            'status' => Concern::STATUS_RESOLVED,
            'instructor_response' => 'Unauthorized',
        ]);
        $bobRespond->assertSessionHas('error');

        // Instructor CAN view and respond cleanly
        $this->withSession(['active_user_id' => $course->instructor_id]);
        $instView = $this->get('/concerns');
        $instView->assertStatus(200);
        $instView->assertSee('Secret Teammate Conflict');

        $instResp = $this->post('/concerns/' . $concern->id . '/respond', [
            'status' => Concern::STATUS_RESOLVED,
            'instructor_response' => 'Reviewed git history and adjusted contribution factor.',
        ]);
        $instResp->assertSessionHas('success');

        // Author Alice sees updated status and instructor response
        $this->withSession(['active_user_id' => $alice->id]);
        $aliceView = $this->get('/concerns');
        $aliceView->assertStatus(200);
        $aliceView->assertSee('Secret Teammate Conflict');
        $aliceView->assertSee('Reviewed git history and adjusted contribution factor.');
    }

    public function test_f20_csv_and_pdf_exports_match_on_screen_data_and_enforce_privacy(): void
    {
        [$course, $team, $students] = $this->seedThreeMemberTeam();
        [$alice, $bob] = $students;

        Task::create([
            'team_id' => $team->id,
            'assignee_id' => $alice->id,
            'title' => 'Feature Delivery',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => $bob->id,
            'verified_at' => '2026-12-26 12:00:00',
        ]);

        $this->withSession(['active_user_id' => $course->instructor_id]);

        // Visit HTML report first so on-screen values are generated cleanly
        $htmlResp = $this->get('/reports?team_id=' . $team->id);
        $htmlResp->assertStatus(200);
        $htmlResp->assertSee('Alice');
        $htmlResp->assertSee('30.00');

        // CSV Export matches on-screen names & scores
        $csvResp = $this->get('/reports/export/csv?team_id=' . $team->id);
        $csvResp->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csvBody = $csvResp->getContent();
        $this->assertStringContainsString('Alice', $csvBody);
        $this->assertStringContainsString('30.00', $csvBody);
        $this->assertStringContainsString('Bob', $csvBody);

        // PDF Export starts with %PDF-1.4 and contains matching report lines
        $pdfResp = $this->get('/reports/export/pdf?team_id=' . $team->id);
        $pdfResp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));
        $pdfBytes = $pdfResp->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdfBytes);
        $this->assertStringContainsString('Alice', $pdfBytes);
        $this->assertStringContainsString('30.00', $pdfBytes);

        // Privacy: student Bob cannot export Alice's individual grade report
        $this->withSession(['active_user_id' => $bob->id]);
        $blockedResp = $this->get('/reports/export/csv?team_id=' . $team->id . '&user_id=' . $alice->id);
        $blockedResp->assertSessionHas('error');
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

        Schema::create('concerns', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id');
            $t->foreignId('team_id');
            $t->string('subject');
            $t->text('message');
            $t->string('status')->default('pending');
            $t->text('instructor_response')->nullable();
            $t->foreignId('responded_by')->nullable();
            $t->dateTime('responded_at')->nullable();
            $t->timestamps();
        });

        Schema::create('grade_suggestions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id');
            $t->foreignId('team_id');
            $t->foreignId('course_id');
            $t->foreignId('fairness_score_id')->nullable();
            $t->decimal('suggested_factor', 4, 2)->default(1.00);
            $t->decimal('final_factor', 4, 2)->default(1.00);
            $t->boolean('is_overridden')->default(false);
            $t->text('override_reason')->nullable();
            $t->foreignId('instructor_id')->nullable();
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
