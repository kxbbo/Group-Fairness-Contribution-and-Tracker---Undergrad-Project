<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\PeerRating;
use App\Models\PeerRound;
use App\Models\RatingFlag;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\RatingIntegrityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RatingIntegritySprint2Test extends TestCase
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

    public function test_rule_based_fallback_runs_when_python_service_is_down(): void
    {
        [$course, $team, $students] = $this->seedBasicTeam();
        $round = PeerRound::create([
            'course_id' => $course->id,
            'round_number' => 1,
            'title' => 'Round 1',
            'opens_at' => '2026-12-01 00:00:00',
            'closes_at' => '2026-12-15 23:59:59',
            'status' => PeerRound::STATUS_OPEN,
        ]);

        // Student 0 submits all-identical 5/5 scores (uniform_scoring)
        foreach ([1, 2] as $rateeIdx) {
            PeerRating::create([
                'round_id' => $round->id,
                'rater_id' => $students[0]->id,
                'ratee_id' => $students[$rateeIdx]->id,
                'effort' => 5,
                'reliability' => 5,
                'communication' => 5,
                'quality' => 5,
                'submitted_at' => '2026-12-09 10:00:00',
            ]);
        }

        // Simulate Python service unreachable
        $service = new RatingIntegrityService('http://127.0.0.1:59999', function () {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'Connection refused'];
        });

        $result = $service->analyzeRound($round, $course->instructor_id);

        $this->assertSame('php_fallback', $result['source']);
        $this->assertGreaterThanOrEqual(1, $result['flags_count']);
        $this->assertDatabaseHas('rating_flags', [
            'round_id' => $round->id,
            'rater_id' => $students[0]->id,
            'flag_type' => RatingFlag::TYPE_UNIFORM,
        ]);
    }

    public function test_python_service_integration_and_instructor_vs_student_visibility(): void
    {
        [$course, $team, $students] = $this->seedBasicTeam();

        $round = PeerRound::create([
            'course_id' => $course->id,
            'round_number' => 1,
            'title' => 'Round 1',
            'opens_at' => '2026-12-01 00:00:00',
            'closes_at' => '2026-12-15 23:59:59',
            'status' => PeerRound::STATUS_OPEN,
        ]);

        PeerRating::create([
            'round_id' => $round->id,
            'rater_id' => $students[0]->id,
            'ratee_id' => $students[1]->id,
            'effort' => 5, 'reliability' => 5, 'communication' => 5, 'quality' => 5,
            'submitted_at' => '2026-12-09 10:00:00',
        ]);
        PeerRating::create([
            'round_id' => $round->id,
            'rater_id' => $students[0]->id,
            'ratee_id' => $students[2]->id,
            'effort' => 5, 'reliability' => 5, 'communication' => 5, 'quality' => 5,
            'submitted_at' => '2026-12-09 10:00:00',
        ]);

        // Mock healthy Python FastAPI service response
        $service = new RatingIntegrityService('http://127.0.0.1:8002', function () use ($round, $students) {
            return [
                'ok' => true,
                'status' => 200,
                'body' => json_encode([
                    'round_id' => $round->id,
                    'engine' => 'python_fastapi_rule_based',
                    'flags' => [
                        [
                            'round_id' => $round->id,
                            'rater_id' => $students[0]->id,
                            'flag_type' => RatingFlag::TYPE_UNIFORM,
                            'anomaly_score' => 0.9000,
                            'severity' => RatingFlag::SEVERITY_HIGH,
                            'flag_details' => ['reason' => 'All uniform 5/5 scores'],
                        ],
                    ],
                ]),
                'error' => null,
            ];
        });

        $integrity = $service->analyzeRound($round, $course->instructor_id);
        $this->assertSame('python_service', $integrity['source']);
        $this->assertDatabaseHas('rating_flags', [
            'round_id' => $round->id,
            'rater_id' => $students[0]->id,
            'flag_type' => RatingFlag::TYPE_UNIFORM,
        ]);

        $flag = RatingFlag::where('round_id', $round->id)->first();
        $this->assertNotNull($flag);

        // Instructor sees F17 flags and can mark reviewed
        $this->withSession(['active_user_id' => $course->instructor_id])
            ->get(route('evaluations.index'))
            ->assertStatus(200)
            ->assertSee('F17: AI Rating Integrity Flags')
            ->assertSee('Uniform Scoring');

        $this->withSession(['active_user_id' => $course->instructor_id])
            ->post(route('evaluations.reviewFlag', ['flagId' => $flag->id]))
            ->assertRedirect(route('evaluations.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('rating_flags', [
            'id' => $flag->id,
            'is_reviewed' => 1,
            'reviewed_by' => $course->instructor_id,
        ]);

        // Student never sees F17 rater identity flags
        $this->withSession(['active_user_id' => $students[1]->id])
            ->get(route('evaluations.index'))
            ->assertStatus(200)
            ->assertDontSee('F17: AI Rating Integrity Flags');

        // Instructor sample data helper works cleanly
        $this->withSession(['active_user_id' => $course->instructor_id])
            ->post(route('evaluations.seedDemo'))
            ->assertRedirect(route('evaluations.index'))
            ->assertSessionHas('success');

        $this->assertGreaterThanOrEqual(6, PeerRating::where('round_id', $round->id)->count());
    }

    private function seedBasicTeam(): array
    {
        $instructor = User::create([
            'name' => 'Dr. Sarah',
            'email' => 'instructor@test.edu',
            'password' => 'secret',
            'role' => 'instructor',
        ]);

        $students = [];
        foreach (['Alex', 'Brian', 'Clara'] as $i => $name) {
            $students[] = User::create([
                'name' => $name,
                'email' => "student{$i}@test.edu",
                'password' => 'secret',
                'role' => 'student',
            ]);
        }

        $course = Course::create([
            'instructor_id' => $instructor->id,
            'code' => 'CSE470',
            'title' => 'Software Engineering',
            'formula_weights' => ['tasks' => 30, 'peer_rating' => 30, 'hours' => 15, 'evidence' => 15, 'attendance' => 10],
        ]);

        $team = Team::create([
            'course_id' => $course->id,
            'name' => 'Team Alpha',
            'invite_code' => 'ALPHA1',
            'leader_id' => $students[0]->id,
        ]);

        foreach ($students as $s) {
            TeamMember::create([
                'team_id' => $team->id,
                'user_id' => $s->id,
                'role_title' => 'Member',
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
