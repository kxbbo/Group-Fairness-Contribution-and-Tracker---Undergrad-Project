<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\EvidenceFile;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\Milestone;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\TimeLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContributionAnalyticsTest extends TestCase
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

    public function test_student_sees_only_own_metrics_with_team_average_and_date_filter(): void
    {
        $instructor = $this->createUser('Instructor', 'instructor');
        $student = $this->createUser('Student One');
        $otherStudent = $this->createUser('Student Two');
        $course = $this->createCourse($instructor);
        $team = $this->createTeam($course, $student);
        $this->addMember($team, $otherStudent);

        $firstTask = $this->createTask($team, $student, 3, '2026-03-05 12:00:00');
        $this->createTask($team, $otherStudent, 1, '2026-03-06 12:00:00');
        $this->createTask($team, $student, 5, '2026-02-01 12:00:00');

        $this->createTimeLog($student, $firstTask, '2026-03-05 09:00:00', 120, 'approved');
        $this->createTimeLog($student, $firstTask, '2026-03-05 11:00:00', 600, 'pending');
        $this->createMeeting($team, '2026-03-05 13:00:00', $student);
        $this->createMeeting($team, '2026-03-06 13:00:00');
        $this->createEvidence($firstTask, $student, '2026-03-05 14:00:00');

        $response = $this->actingAs($student)
            ->get(route('analytics.show', [
                'teamId' => $team->id,
                'from' => '2026-03-01',
                'to' => '2026-03-10',
            ]))
            ->assertOk()
            ->assertSee('Contribution Analytics')
            ->assertSee('Team average')
            ->assertViewHas('visibleMembers')
            ->assertViewHas('report');

        $visibleMembers = $response->viewData('visibleMembers');
        $this->assertCount(1, $visibleMembers);
        $this->assertSame($student->id, $visibleMembers[0]['id']);
        $this->assertSame(75.0, $visibleMembers[0]['task_share']);
        $this->assertSame(2.0, $visibleMembers[0]['hours']);
        $this->assertSame(50.0, $visibleMembers[0]['attendance_rate']);
        $this->assertSame(1, $visibleMembers[0]['evidence_count']);
        $this->assertSame(4, $visibleMembers[0]['activity_count']);
        $this->assertSame(50.0, $response->viewData('report')['averages']['task_share']);
        $this->assertSame(2, $response->viewData('report')['meeting_count']);
    }

    public function test_course_instructor_can_view_all_members_and_date_validation_is_enforced(): void
    {
        $instructor = $this->createUser('Instructor', 'instructor');
        $student = $this->createUser('Student One');
        $otherStudent = $this->createUser('Student Two');
        $course = $this->createCourse($instructor);
        $team = $this->createTeam($course, $student);
        $this->addMember($team, $otherStudent);

        $response = $this->actingAs($instructor)
            ->get(route('analytics.show', $team->id))
            ->assertOk();

        $this->assertCount(2, $response->viewData('visibleMembers'));
        $this->assertTrue($response->viewData('canViewAllMembers'));

        $this->actingAs($instructor)
            ->from(route('analytics.show', $team->id))
            ->get(route('analytics.show', [
                'teamId' => $team->id,
                'from' => '2026-03-10',
                'to' => '2026-03-01',
            ]))
            ->assertSessionHasErrors('to');
    }

    public function test_non_member_and_non_course_instructor_cannot_view_team_analytics(): void
    {
        $instructor = $this->createUser('Instructor', 'instructor');
        $student = $this->createUser('Student One');
        $outsider = $this->createUser('Outsider');
        $course = $this->createCourse($instructor);
        $team = $this->createTeam($course, $student);

        $this->actingAs($outsider)
            ->get(route('analytics.show', $team->id))
            ->assertForbidden();
    }

    public function test_rush_report_uses_milestone_windows_and_the_strict_fifty_percent_threshold(): void
    {
        $instructor = $this->createUser('Instructor', 'instructor');
        $rushingMember = $this->createUser('Rushing Member');
        $steadyMember = $this->createUser('Steady Member');
        $noDataMember = $this->createUser('No Data Member');
        $course = $this->createCourse($instructor, '2026-01-01 00:00:00');
        $team = $this->createTeam($course, $rushingMember);
        $this->addMember($team, $steadyMember);
        $this->addMember($team, $noDataMember);

        $firstMilestone = $this->createMilestone($course, 'First milestone', '2026-01-11 00:00:00');
        $secondMilestone = $this->createMilestone($course, 'Second milestone', '2026-01-21 00:00:00');

        $this->createTask($team, $rushingMember, 2, '2026-01-05 00:00:00', $firstMilestone);
        $lateTask = $this->createTask($team, $rushingMember, 3, '2026-01-10 00:00:00', $firstMilestone);
        $this->createTask($team, $steadyMember, 2, '2026-01-05 00:00:00', $firstMilestone);
        $this->createTask($team, $steadyMember, 2, '2026-01-10 00:00:00', $firstMilestone);
        $this->createTask($team, $rushingMember, 4, '2026-01-20 00:00:00', $secondMilestone);
        $this->createEvidence($lateTask, $rushingMember, '2026-01-10 01:00:00');
        $this->createTimeLog($rushingMember, $lateTask, '2026-01-10 02:00:00', 90, 'approved');

        $response = $this->actingAs($instructor)
            ->get(route('rush.show', $team->id))
            ->assertOk()
            ->assertSee('Rush Timeline')
            ->assertSee('Insufficient verified work');

        $reports = $response->viewData('reports');
        $firstRows = collect($reports[0]['members'])->keyBy('id');
        $this->assertSame('2026-01-01', $reports[0]['period_start']->toDateString());
        $this->assertSame('2026-01-09', $reports[0]['rush_start']->toDateString());
        $this->assertSame(60.0, $firstRows[$rushingMember->id]['rush_share']);
        $this->assertSame('rushing', $firstRows[$rushingMember->id]['status']);
        $this->assertSame(1, $firstRows[$rushingMember->id]['rush_evidence_count']);
        $this->assertSame(1.5, $firstRows[$rushingMember->id]['rush_hours']);
        $this->assertSame(50.0, $firstRows[$steadyMember->id]['rush_share']);
        $this->assertSame('steady', $firstRows[$steadyMember->id]['status']);
        $this->assertSame('no_data', $firstRows[$noDataMember->id]['status']);

        $secondRows = collect($reports[1]['members'])->keyBy('id');
        $this->assertSame('2026-01-11', $reports[1]['period_start']->toDateString());
        $this->assertSame(100.0, $secondRows[$rushingMember->id]['rush_share']);
    }

    public function test_student_rush_view_only_contains_their_own_member_row(): void
    {
        $instructor = $this->createUser('Instructor', 'instructor');
        $student = $this->createUser('Student One');
        $otherStudent = $this->createUser('Private Teammate');
        $course = $this->createCourse($instructor, '2026-01-01 00:00:00');
        $team = $this->createTeam($course, $student);
        $this->addMember($team, $otherStudent);
        $this->createMilestone($course, 'Milestone', '2026-01-11 00:00:00');

        $response = $this->actingAs($student)
            ->get(route('rush.show', $team->id))
            ->assertOk();

        $this->assertCount(1, $response->viewData('reports')[0]['members']);
        $this->assertSame($student->id, $response->viewData('reports')[0]['members'][0]['id']);
        $this->assertFalse($response->viewData('canViewAllMembers'));
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('student');
            $table->json('skills')->nullable();
            $table->json('availability')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instructor_id')->constrained('users');
            $table->string('code');
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('team_size_min')->default(1);
            $table->unsignedTinyInteger('team_size_max')->default(5);
            $table->unsignedTinyInteger('evaluation_rounds_count')->default(1);
            $table->json('formula_weights')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('name');
            $table->string('invite_code')->unique();
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('locked')->default(false);
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('team_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role_title')->nullable();
            $table->dateTime('joined_at')->nullable();
            $table->dateTime('left_at')->nullable();
            $table->timestamps();
        });

        Schema::create('milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('deadline');
            $table->decimal('weight_percent', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained('milestones')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('difficulty_weight')->default(1);
            $table->string('status')->default(Task::STATUS_TO_DO);
            $table->dateTime('due_date')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('contribution_splits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('declared_percent', 5, 2);
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('task_handovers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('percent_done', 5, 2);
            $table->text('handover_note');
            $table->timestamps();
        });

        Schema::create('time_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->unsignedInteger('duration_minutes');
            $table->text('description')->nullable();
            $table->boolean('has_evidence')->default(false);
            $table->string('status')->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->boolean('plausibility_flag')->default(false);
            $table->string('plausibility_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('evidence_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('uploader_id')->constrained('users')->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size_bytes')->default(0);
            $table->string('mime_type')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('sha256_hash', 64)->default('');
            $table->boolean('is_altered')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('title');
            $table->text('agenda');
            $table->text('minutes')->nullable();
            $table->string('check_in_code');
            $table->dateTime('code_expires_at');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('meeting_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->dateTime('check_in_time');
            $table->string('status')->default('present');
            $table->timestamps();
        });
    }

    private function createUser(string $name, string $role = 'student'): User
    {
        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . uniqid('.') . '@example.test',
            'password' => 'password',
            'role' => $role,
        ]);
    }

    private function createCourse(User $instructor, ?string $createdAt = null): Course
    {
        $course = Course::create([
            'instructor_id' => $instructor->id,
            'code' => 'CSE470',
            'title' => 'Software Engineering',
            'description' => null,
            'team_size_min' => 1,
            'team_size_max' => 5,
            'evaluation_rounds_count' => 1,
            'formula_weights' => ['tasks' => 30, 'peer_rating' => 30, 'hours' => 15, 'evidence' => 15, 'attendance' => 10],
            'is_active' => true,
        ]);

        if ($createdAt) {
            DB::table('courses')->where('id', $course->id)->update(['created_at' => $createdAt]);
            $course->refresh();
        }

        return $course;
    }

    private function createTeam(Course $course, User $leader): Team
    {
        $team = Team::create([
            'course_id' => $course->id,
            'name' => 'Test Team',
            'invite_code' => uniqid('TEAM'),
            'leader_id' => $leader->id,
        ]);
        $this->addMember($team, $leader);

        return $team;
    }

    private function addMember(Team $team, User $user): void
    {
        TeamMember::create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role_title' => 'Member',
            'joined_at' => Carbon::now(),
        ]);
    }

    private function createMilestone(Course $course, string $title, string $deadline): Milestone
    {
        return Milestone::create([
            'course_id' => $course->id,
            'title' => $title,
            'description' => null,
            'deadline' => $deadline,
            'weight_percent' => 50,
        ]);
    }

    private function createTask(
        Team $team,
        User $assignee,
        int $weight,
        string $verifiedAt,
        ?Milestone $milestone = null
    ): Task {
        return Task::create([
            'team_id' => $team->id,
            'milestone_id' => $milestone?->id,
            'assignee_id' => $assignee->id,
            'title' => 'Verified task',
            'description' => null,
            'difficulty_weight' => $weight,
            'status' => Task::STATUS_DONE,
            'due_date' => null,
            'verified_by' => Course::query()->findOrFail($team->course_id)->instructor_id,
            'verified_at' => $verifiedAt,
        ]);
    }

    private function createTimeLog(User $user, Task $task, string $startTime, int $minutes, string $status): void
    {
        TimeLog::create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'start_time' => $startTime,
            'end_time' => Carbon::parse($startTime)->addMinutes($minutes),
            'duration_minutes' => $minutes,
            'description' => 'Work session',
            'has_evidence' => false,
            'status' => $status,
            'approved_by' => $status === 'approved' ? $task->team->leader_id : null,
            'approved_at' => $status === 'approved' ? Carbon::parse($startTime)->addHours(1) : null,
        ]);
    }

    private function createMeeting(Team $team, string $startsAt, ?User $attendee = null): Meeting
    {
        $meeting = Meeting::create([
            'team_id' => $team->id,
            'title' => 'Analytics test meeting',
            'agenda' => 'Test attendance metrics.',
            'minutes' => null,
            'check_in_code' => 'ANALYT',
            'code_expires_at' => Carbon::parse($startsAt)->addHour(),
            'starts_at' => $startsAt,
            'ends_at' => null,
        ]);

        if ($attendee) {
            MeetingAttendance::create([
                'meeting_id' => $meeting->id,
                'user_id' => $attendee->id,
                'check_in_time' => $startsAt,
                'status' => 'present',
            ]);
        }

        return $meeting;
    }

    private function createEvidence(Task $task, User $uploader, string $createdAt): void
    {
        $file = EvidenceFile::create([
            'task_id' => $task->id,
            'uploader_id' => $uploader->id,
            'file_name' => 'evidence.txt',
            'file_path' => 'evidence.txt',
            'file_size_bytes' => 10,
            'mime_type' => 'text/plain',
            'version' => 1,
            'sha256_hash' => str_repeat('a', 64),
            'is_altered' => false,
            'notes' => null,
        ]);
        DB::table('evidence_files')->where('id', $file->id)->update(['created_at' => $createdAt]);
    }
}
