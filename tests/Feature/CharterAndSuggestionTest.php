<?php

namespace Tests\Feature;

use App\Models\Charter;
use App\Models\Course;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\CharterService;
use App\Services\TeamSuggestionService;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CharterAndSuggestionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
            'queue.default' => 'sync',
        ]);

        DB::purge('sqlite');

        $connection = DB::connection();

        $this->assertTrue($this->app->runningUnitTests());
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());

        $this->createSchema();
    }

    public function test_edit_resets_acceptances_and_full_acceptance_blocks_editing(): void
    {
        [$course, $instructor, $students] = $this->data(3);

        $team = Team::create([
            'course_id' => $course->id,
            'name' => 'A',
            'invite_code' => 'AAAA',
        ]);

        foreach ($students as $s) {
            TeamMember::create([
                'team_id' => $team->id,
                'user_id' => $s->id,
                'joined_at' => now(),
            ]);
        }

        $service = app(CharterService::class);

        $text = [
            'roles_description' => 'r',
            'meeting_times' => 'm',
            'late_policy' => 'l',
        ];

        $service->save($team, $text, $students[0]);
        $service->accept($team, 1, $students[0]);

        $service->save(
            $team,
            ['late_policy' => 'new'] + $text,
            $students[1]
        );

        $charter = Charter::first();

        $this->assertSame(2, $charter->version);
        $this->assertCount(
            3,
            $service->pendingMembers($team, $charter)
        );

        foreach ($students as $s) {
            $service->accept($team, 2, $s);
        }

        $this->assertTrue(Charter::first()->is_fully_accepted);

        $this->expectException(DomainException::class);

        $service->save($team, $text, $students[0]);
    }

    public function test_every_student_is_placed_once_within_size_limits(): void
    {
        [$course, $instructor, $students] = $this->data(11);

        $service = app(TeamSuggestionService::class);

        $groups = $service->suggest($course);

        $ids = collect($groups)
            ->flatten()
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            collect($students)->pluck('id')->sort()->values()->all(),
            $ids
        );

        foreach ($groups as $g) {
            $this->assertGreaterThanOrEqual(3, count($g));
            $this->assertLessThanOrEqual(5, count($g));
        }

        $service->accept($course, $groups, $instructor);

        $this->assertSame(11, TeamMember::count());
    }

    public function test_pages_load_and_forms_work(): void
    {
        [$course, $instructor, $students] = $this->data(4);

        // Student skill profile.

        $this->withSession([
            'active_user_id' => $students[0]->id,
        ]);

        $this->get(route('skills.edit'))
            ->assertOk();

        $this->post(route('skills.update'), [
            'skills' => 'PHP, SQL',
            'availability' => [
                'monday' => '10:00-12:00',
            ],
        ])
            ->assertRedirect(route('skills.edit'))
            ->assertSessionHas('success');

        // Reject invalid availability.

        $this->post(route('skills.update'), [
            'skills' => 'PHP',
            'availability' => [
                'monday' => '14:00-12:00',
            ],
        ])->assertSessionHasErrors();

        // Students cannot access instructor suggestions.

        $this->get(route('suggestions.index'))
            ->assertForbidden();

        // Instructor generates team suggestions.

        $this->withSession([
            'active_user_id' => $instructor->id,
        ]);

        $this->post(route('suggestions.generate'), [
            'course_id' => $course->id,
        ])->assertRedirect();

        $this->get(route('suggestions.index'))
            ->assertOk()
            ->assertSee('Suggested team 1');

        // Instructor accepts the suggested team.

        $assignment = collect($students)
            ->mapWithKeys(fn ($s) => [$s->id => 1])
            ->all();

        $this->post(route('suggestions.accept'), [
            'course_id' => $course->id,
            'assignment' => $assignment,
        ])->assertSessionHas('success');

        // Verify F2 integration.

        $team = Team::first();

        $this->get(route('teams.show', $team->id))
            ->assertOk();

        $this->get(route('charters.index'))
            ->assertOk()
            ->assertSee('No charter');

        // Student creates and accepts the team charter.

        $this->withSession([
            'active_user_id' => $students[0]->id,
        ]);

        $this->post(route('charters.save', $team->id), [
            'roles_description' => 'r',
            'meeting_times' => 'm',
            'late_policy' => 'l',
        ])->assertSessionHas('success');

        $this->post(route('charters.accept', $team->id), [
            'version' => 1,
            'agree' => 1,
        ])->assertSessionHas('success');

        $this->get(route('charters.show', $team->id))
            ->assertOk()
            ->assertSee('Not accepted yet');
    }

    public function test_impossible_split_is_rejected(): void
    {
        $this->expectException(DomainException::class);

        app(TeamSuggestionService::class)->teamSizes(7, 4, 5);
    }

    private function data(int $count): array
    {
        $make = fn (string $name, string $role) => User::create([
            'name' => $name,
            'email' => "$name@test.com",
            'password' => 'secret',
            'role' => $role,
            'skills' => ['PHP'],
            'availability' => [
                'monday' => ['10:00-14:00'],
            ],
        ]);

        $instructor = $make('teacher', 'instructor');

        $course = Course::create([
            'instructor_id' => $instructor->id,
            'code' => 'CSE470',
            'title' => 'SE',
            'team_size_min' => 3,
            'team_size_max' => 5,
            'formula_weights' => ['tasks' => 100],
        ]);

        $students = [];

        for ($i = 0; $i < $count; $i++) {
            $students[] = $make("student$i", 'student');
        }

        return [$course, $instructor, $students];
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->string('role');
            $t->json('skills')->nullable();
            $t->json('availability')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('instructor_id');
            $t->string('code');
            $t->string('title');
            $t->text('description')->nullable();
            $t->integer('team_size_min');
            $t->integer('team_size_max');
            $t->integer('evaluation_rounds_count')->default(2);
            $t->json('formula_weights');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('course_id');
            $t->string('name');
            $t->string('invite_code');
            $t->unsignedBigInteger('leader_id')->nullable();
            $t->boolean('locked')->default(false);
            $t->dateTime('locked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('team_members', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('team_id');
            $t->unsignedBigInteger('user_id');
            $t->string('role_title')->nullable();
            $t->dateTime('joined_at');
            $t->dateTime('left_at')->nullable();
            $t->timestamps();
        });

        Schema::create('charters', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('team_id');
            $t->text('roles_description');
            $t->text('meeting_times');
            $t->text('late_policy');
            $t->integer('version');
            $t->boolean('is_fully_accepted');
            $t->timestamps();
        });

        Schema::create('charter_acceptances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('charter_id');
            $t->unsignedBigInteger('user_id');
            $t->integer('charter_version');
            $t->dateTime('accepted_at');
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('action');
            $t->string('entity_type');
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('old_values')->nullable();
            $t->text('new_values')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->nullable();
        });
    }
}