<?php

namespace Tests\Feature;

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

class TimeLogTest extends TestCase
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

    public function test_guest_is_redirected_to_login_for_time_logs(): void
    {
        $this->get(route('time-logs.index'))
            ->assertRedirect(route('login'));
    }

    public function test_user_can_sign_in(): void
    {
        $student = $this->createUser('Student');

        $this->post(route('login.store'), [
            'email' => $student->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('time-logs.index'));

        $this->assertAuthenticatedAs($student);
    }

    public function test_schema_upgrade_preserves_legacy_time_log_data(): void
    {
        Schema::drop('time_logs');
        Schema::create('time_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('task_id');
            $table->dateTime('start_time');
            $table->dateTime('end_time');
            $table->unsignedInteger('minutes');
            $table->text('work_description')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        DB::table('time_logs')->insert([
            'user_id' => 3,
            'task_id' => 1,
            'start_time' => '2026-11-09 10:00:00',
            'end_time' => '2026-11-09 13:00:00',
            'minutes' => 180,
            'work_description' => 'Legacy log text.',
            'approved_by' => 3,
        ]);

        $migration = require base_path('database/migrations/2026_12_08_101507_align_time_logs_schema.php');
        $migration->up();

        $this->assertDatabaseHas('time_logs', [
            'duration_minutes' => 180,
            'description' => 'Legacy log text.',
            'has_evidence' => false,
            'status' => 'approved',
        ]);
        $this->assertFalse(Schema::hasColumn('time_logs', 'minutes'));
        $this->assertFalse(Schema::hasColumn('time_logs', 'work_description'));
    }

    public function test_student_can_create_a_valid_time_log(): void
    {
        $student = $this->createUser('Student');
        $task = $this->createTask($student);

        $this->actingAs($student)
            ->post(route('time-logs.store'), [
                'start_time' => $this->todayAt('09:00'),
                'end_time' => $this->todayAt('10:30'),
                'task_id' => $task->id,
                'description' => 'Completed the task implementation.',
            ])
            ->assertRedirect(route('time-logs.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('time_logs', [
            'user_id' => $student->id,
            'task_id' => $task->id,
            'duration_minutes' => 90,
            'description' => 'Completed the task implementation.',
            'has_evidence' => false,
            'status' => 'pending',
        ]);
    }

    public function test_time_log_is_rejected_when_it_overlaps_an_existing_log(): void
    {
        $student = $this->createUser('Student');
        $task = $this->createTask($student);
        $this->createTimeLog($student, $task, '09:00', '10:00', 60);

        $this->actingAs($student)
            ->from(route('time-logs.create'))
            ->post(route('time-logs.store'), [
                'start_time' => $this->todayAt('09:30'),
                'end_time' => $this->todayAt('10:30'),
                'task_id' => $task->id,
                'description' => 'Overlapping entry.',
            ])
            ->assertRedirect(route('time-logs.create'))
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('time_logs', 1);
    }

    public function test_time_log_is_rejected_when_daily_total_exceeds_960_minutes(): void
    {
        $student = $this->createUser('Student');
        $task = $this->createTask($student);
        $this->createTimeLog($student, $task, '00:00', '15:00', 900);

        $this->actingAs($student)
            ->from(route('time-logs.create'))
            ->post(route('time-logs.store'), [
                'start_time' => $this->todayAt('15:30'),
                'end_time' => $this->todayAt('16:31'),
                'task_id' => $task->id,
                'description' => 'Exceeds the daily limit.',
            ])
            ->assertRedirect(route('time-logs.create'))
            ->assertSessionHasErrors('end_time');

        $this->assertDatabaseCount('time_logs', 1);
    }

    public function test_team_leader_can_approve_a_pending_time_log(): void
    {
        $leader = $this->createUser('Team Leader');
        $student = $this->createUser('Student');

        $team = Team::create([
            'name' => 'Test Team',
            'invite_code' => 'TESTTEAM',
            'leader_id' => $leader->id,
        ]);

        TeamMember::create([
            'team_id' => $team->id,
            'user_id' => $student->id,
            'role_title' => 'Member',
            'joined_at' => Carbon::now(),
        ]);

        $task = $this->createTask($student, $team);
        $timeLog = $this->createTimeLog($student, $task, '09:00', '10:00', 60);

        $this->actingAs($leader)
            ->post(route('time-logs.approve', $timeLog))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('time_logs', [
            'id' => $timeLog->id,
            'status' => 'approved',
            'approved_by' => $leader->id,
        ]);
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

        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('invite_code')->unique();
            $table->foreignId('leader_id')->nullable()->constrained('users')->nullOnDelete();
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

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->timestamps();
        });

        $migration = require base_path('database/migrations/2026_12_08_101506_create_time_logs_table.php');
        $migration->up();
    }

    private function createUser(string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
            'password' => 'password',
            'role' => 'student',
        ]);
    }

    private function createTask(User $assignee, ?Team $team = null): Task
    {
        return Task::create([
            'team_id' => $team?->id,
            'assignee_id' => $assignee->id,
            'title' => 'Test task',
        ]);
    }

    private function createTimeLog(
        User $user,
        Task $task,
        string $startTime,
        string $endTime,
        int $durationMinutes
    ): TimeLog {
        return TimeLog::create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'start_time' => $this->todayAt($startTime),
            'end_time' => $this->todayAt($endTime),
            'duration_minutes' => $durationMinutes,
            'has_evidence' => false,
            'status' => 'pending',
        ]);
    }

    private function todayAt(string $time): string
    {
        return Carbon::today()->setTimeFromTimeString($time)->toDateTimeString();
    }
}
