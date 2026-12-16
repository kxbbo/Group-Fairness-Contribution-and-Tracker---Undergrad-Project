<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingAttendance;
use App\Models\Task;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MeetingTest extends TestCase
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

    public function test_team_leader_can_create_meeting_and_rotate_code(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $team = $this->createTeam($leader);

        $this->actingAs($leader)
            ->post(route('meetings.store', $team->id), [
                'title' => 'Sprint Review',
                'agenda' => 'Review progress and assign next tasks.',
                'starts_at' => Carbon::now()->addHour()->toDateTimeString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $meeting = Meeting::firstOrFail();
        $oldCode = $meeting->check_in_code;
        $this->assertDatabaseHas('meetings', [
            'team_id' => $team->id,
            'title' => 'Sprint Review',
        ]);

        $this->actingAs($leader)
            ->post(route('meetings.rotateCode', $meeting->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $meeting->refresh();
        $this->assertNotSame($oldCode, $meeting->check_in_code);
    }

    public function test_team_member_can_check_in_once_with_valid_code(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $member = $this->createUser('Member');
        $team = $this->createTeam($leader);
        $this->addMember($team, $member);
        $meeting = $this->createMeeting($team);

        $this->actingAs($member)
            ->post(route('meetings.checkIn', $meeting->id), [
                'check_in_code' => $meeting->check_in_code,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('meeting_attendances', [
            'meeting_id' => $meeting->id,
            'user_id' => $member->id,
            'status' => 'present',
        ]);

        $this->actingAs($member)
            ->post(route('meetings.checkIn', $meeting->id), [
                'check_in_code' => $meeting->check_in_code,
            ])
            ->assertSessionHasErrors('check_in_code');

        $this->assertDatabaseCount('meeting_attendances', 1);
    }

    public function test_invalid_or_expired_code_is_rejected(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $member = $this->createUser('Member');
        $team = $this->createTeam($leader);
        $this->addMember($team, $member);
        $meeting = $this->createMeeting($team);
        $meeting->update(['code_expires_at' => Carbon::now()->subMinute()]);

        $this->actingAs($member)
            ->from(route('meetings.show', $meeting->id))
            ->post(route('meetings.checkIn', $meeting->id), [
                'check_in_code' => $meeting->check_in_code,
            ])
            ->assertRedirect(route('meetings.show', $meeting->id))
            ->assertSessionHasErrors('check_in_code');

        $this->assertDatabaseCount('meeting_attendances', 0);
    }

    public function test_leader_can_save_minutes(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $team = $this->createTeam($leader);
        $meeting = $this->createMeeting($team);

        $this->actingAs($leader)
            ->put(route('meetings.minutes', $meeting->id), [
                'minutes' => 'Decided to finish evidence uploads by Friday.',
                'ends_at' => Carbon::now()->toDateTimeString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('meetings', [
            'id' => $meeting->id,
            'minutes' => 'Decided to finish evidence uploads by Friday.',
        ]);
    }

    public function test_team_leader_can_render_meeting_pages(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $team = $this->createTeam($leader);
        $meeting = $this->createMeeting($team);

        $this->actingAs($leader)
            ->get(route('meetings.create', $team->id))
            ->assertOk()
            ->assertSee('Create Meeting');

        $this->actingAs($leader)
            ->get(route('meetings.show', $meeting->id))
            ->assertOk()
            ->assertSee('Active check-in code')
            ->assertSee('Meeting Minutes')
            ->assertSee('Action Items');
    }

    public function test_action_item_is_converted_to_task_once(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $member = $this->createUser('Member');
        $team = $this->createTeam($leader);
        $this->addMember($team, $member);
        $meeting = $this->createMeeting($team);

        $actionItem = MeetingActionItem::create([
            'meeting_id' => $meeting->id,
            'converted_task_id' => null,
            'assignee_id' => $member->id,
            'item_description' => 'Prepare the final presentation',
            'due_date' => Carbon::tomorrow()->toDateString(),
        ]);

        $this->actingAs($leader)
            ->post(route('meetings.actionItems.convert', [$meeting->id, $actionItem->id]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $actionItem->refresh();
        $this->assertNotNull($actionItem->converted_task_id);
        $this->assertDatabaseHas('tasks', [
            'id' => $actionItem->converted_task_id,
            'team_id' => $team->id,
            'assignee_id' => $member->id,
            'title' => 'Prepare the final presentation',
            'difficulty_weight' => 1,
            'status' => Task::STATUS_TO_DO,
        ]);

        $this->actingAs($leader)
            ->post(route('meetings.actionItems.convert', [$meeting->id, $actionItem->id]))
            ->assertSessionHas('info');

        $this->assertDatabaseCount('tasks', 1);
    }

    public function test_non_leader_cannot_create_or_rotate_meeting(): void
    {
        $leader = $this->createUser('Leader', 'team_leader');
        $member = $this->createUser('Member');
        $team = $this->createTeam($leader);
        $this->addMember($team, $member);
        $meeting = $this->createMeeting($team);

        $this->actingAs($member)
            ->post(route('meetings.store', $team->id), [
                'title' => 'Unauthorized',
                'agenda' => 'Should not be created.',
                'starts_at' => Carbon::now()->toDateTimeString(),
            ])
            ->assertForbidden();

        $this->actingAs($member)
            ->post(route('meetings.rotateCode', $meeting->id))
            ->assertForbidden();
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
            $table->foreignId('team_id')->nullable()->constrained('teams')->cascadeOnDelete();
            $table->foreignId('milestone_id')->nullable();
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

        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('title');
            $table->text('agenda');
            $table->text('minutes')->nullable();
            $table->string('check_in_code', 32);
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
            $table->unique(['meeting_id', 'user_id']);
        });

        Schema::create('meeting_action_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('converted_task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('item_description');
            $table->date('due_date')->nullable();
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

    private function createTeam(User $leader): Team
    {
        $team = Team::create([
            'name' => 'Test Team',
            'invite_code' => 'TEST' . uniqid(),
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

    private function createMeeting(Team $team): Meeting
    {
        return Meeting::create([
            'team_id' => $team->id,
            'title' => 'Team Meeting',
            'agenda' => 'Discuss project progress.',
            'minutes' => null,
            'check_in_code' => 'ABC123',
            'code_expires_at' => Carbon::now()->addHour(),
            'starts_at' => Carbon::now(),
            'ends_at' => null,
        ]);
    }
}
