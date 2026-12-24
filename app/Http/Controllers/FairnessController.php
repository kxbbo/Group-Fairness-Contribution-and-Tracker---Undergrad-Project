<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ContributionSplit;
use App\Models\Course;
use App\Models\EvidenceFile;
use App\Models\Meeting;
use App\Models\MeetingAttendance;
use App\Models\PeerRating;
use App\Models\PeerRound;
use App\Models\Task;
use App\Models\TaskHandover;
use App\Models\Team;
use App\Models\TimeLog;
use App\Models\User;
use App\Services\FairnessCalculator;
use App\Services\RatingIntegrityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F18: Explainable Fairness Score Breakdown & What-If Formula Simulator (Member 4)
 */
class FairnessController extends Controller
{
    private function getActiveUser(): User
    {
        $userId = session('active_user_id');
        if (!$userId && function_exists('auth')) {
            try {
                $userId = auth()->id();
            } catch (\Throwable $e) {
                $userId = null;
            }
        }
        $user = $userId ? User::find((int) $userId) : null;
        if (!$user) {
            $user = User::first() ?? new User(['id' => 1, 'name' => 'Default User', 'role' => 'student']);
        }
        return $user;
    }

    private function isInstructor(User $user): bool
    {
        return in_array((string) $user->role, ['instructor', 'admin'], true);
    }

    /**
     * Resolve teams visible to the current user (instructors see all; students see their own teams).
     */
    private function visibleTeams(User $activeUser)
    {
        $allTeams = Team::with(['course', 'leader', 'members'])->orderBy('id')->get();
        if ($this->isInstructor($activeUser)) {
            return $allTeams;
        }

        $activeUid = (int) $activeUser->id;
        return $allTeams->filter(function (Team $team) use ($activeUid): bool {
            if ((int) $team->leader_id === $activeUid) {
                return true;
            }
            return $team->members && $team->members->contains('id', $activeUid);
        })->values();
    }

    /**
     * Build shared view payload for a team (either live/stored baseline or simulated weights).
     *
     * @param array<string, float>|null $simulationWeights
     * @return array<string, mixed>
     */
    private function buildDashboardData(
        User $activeUser,
        $teams,
        ?Team $selectedTeam,
        FairnessCalculator $calculator,
        ?array $simulationWeights = null
    ): array {
        $isInstructor = $this->isInstructor($activeUser);
        $baselineRows = [];
        $activeRows = [];
        $baselineWeights = $calculator->resolveWeights($selectedTeam?->course);
        $currentWeights = $simulationWeights ?? $baselineWeights;
        $isSimulation = $simulationWeights !== null;

        if ($selectedTeam !== null) {
            if ($isSimulation) {
                // Never overwrite stored fairness_scores during simulation
                $baselineRows = $calculator->calculateForTeam($selectedTeam, true);
                $activeRows = $calculator->calculateForTeam($selectedTeam, false, $simulationWeights);
            } else {
                $baselineRows = $calculator->calculateForTeam($selectedTeam, true);
                $activeRows = $baselineRows;
            }
        }

        $baselineByUser = [];
        foreach ($baselineRows as $bRow) {
            $baselineByUser[(int) $bRow['user_id']] = $bRow;
        }

        foreach ($activeRows as &$row) {
            $uid = (int) $row['user_id'];
            $baseScore = isset($baselineByUser[$uid])
                ? (float) $baselineByUser[$uid]['total_fairness_score']
                : (float) $row['total_fairness_score'];
            $row['baseline_total_score'] = $baseScore;
            $row['simulation_delta'] = round((float) $row['total_fairness_score'] - $baseScore, 2);
        }
        unset($row);

        // Team aggregates for comparison cards & Chart.js visualizations
        $memberCount = count($activeRows);
        $teamAverage = $memberCount > 0
            ? round(array_sum(array_column($activeRows, 'total_fairness_score')) / $memberCount, 2)
            : 0.0;

        $chartLabels = [];
        $chartTasks = [];
        $chartPeer = [];
        $chartHours = [];
        $chartEvidence = [];
        $chartAttendance = [];
        $chartTotals = [];
        $chartRawPeer = [];
        $chartAdjustedPeer = [];

        foreach ($activeRows as $row) {
            $name = $row['user']->name ?? ('User #' . $row['user_id']);
            $wc = $row['components_breakdown']['weighted_contributions'] ?? [];
            $rm = $row['components_breakdown']['raw_metrics'] ?? [];

            $chartLabels[] = $name;
            $chartTasks[] = (float) ($wc['tasks'] ?? 0);
            $chartPeer[] = (float) ($wc['peer_rating'] ?? 0);
            $chartHours[] = (float) ($wc['hours'] ?? 0);
            $chartEvidence[] = (float) ($wc['evidence'] ?? 0);
            $chartAttendance[] = (float) ($wc['attendance'] ?? 0);
            $chartTotals[] = (float) $row['total_fairness_score'];
            $chartRawPeer[] = (float) ($rm['raw_peer_score_100'] ?? 0);
            $chartAdjustedPeer[] = (float) $row['peer_score'];
        }

        return [
            'activeUser' => $activeUser,
            'isInstructor' => $isInstructor,
            'teams' => $teams,
            'selectedTeam' => $selectedTeam,
            'rows' => $activeRows,
            'baselineRows' => $baselineRows,
            'baselineWeights' => $baselineWeights,
            'activeWeights' => $currentWeights,
            'isSimulation' => $isSimulation,
            'teamAverage' => $teamAverage,
            'chartData' => [
                'labels' => $chartLabels,
                'tasks' => $chartTasks,
                'peer' => $chartPeer,
                'hours' => $chartHours,
                'evidence' => $chartEvidence,
                'attendance' => $chartAttendance,
                'totals' => $chartTotals,
                'rawPeer' => $chartRawPeer,
                'adjustedPeer' => $chartAdjustedPeer,
                'teamAverage' => $teamAverage,
            ],
        ];
    }

    /**
     * F18 Dashboard: Explainable Fairness Breakdown & Interactive What-If Simulator.
     */
    public function index(Request $request): View
    {
        $activeUser = $this->getActiveUser();
        $teams = $this->visibleTeams($activeUser);

        $requestedTeamId = (int) $request->input('team_id', 0);
        $selectedTeam = $requestedTeamId > 0
            ? $teams->firstWhere('id', $requestedTeamId)
            : $teams->first();
        if (!$selectedTeam && $teams->isNotEmpty()) {
            $selectedTeam = $teams->first();
        }

        $calculator = new FairnessCalculator();
        $data = $this->buildDashboardData($activeUser, $teams, $selectedTeam, $calculator);

        return view('fairness.index', $data);
    }

    /**
     * Recalculate and persist fairness scores cleanly for the selected team.
     */
    public function recalculate(Request $request): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        $teams = $this->visibleTeams($activeUser);
        $teamId = (int) $request->input('team_id', 0);
        $team = $teamId > 0 ? $teams->firstWhere('id', $teamId) : $teams->first();

        if (!$team) {
            return redirect()->route('fairness.index')->with('error', 'Team not found or access denied.');
        }

        $calculator = new FairnessCalculator();
        $rows = $calculator->calculateForTeam($team, true);

        return redirect()->route('fairness.index', ['team_id' => $team->id])
            ->with('success', 'Recalculated and saved fairness scores for ' . $team->name . ' (' . count($rows) . ' members).');
    }

    /**
     * Populate varied, realistic Sprint 1-3 demo data across F6-F17 for the selected team
     * so instructors/students can showcase contrasting rankings & What-If weight shifts immediately.
     */
    public function seedDemo(Request $request): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        $teams = $this->visibleTeams($activeUser);
        $teamId = (int) $request->input('team_id', 0);
        $team = $teamId > 0 ? $teams->firstWhere('id', $teamId) : $teams->first();

        if (!$team) {
            return redirect()->route('fairness.index')->with('error', 'Team not found or access denied.');
        }

        $team->loadMissing(['course', 'leader', 'members']);
        $members = [];
        if ($team->members) {
            foreach ($team->members as $m) {
                $members[(int) $m->id] = $m;
            }
        }
        if ($team->leader && !isset($members[(int) $team->leader->id])) {
            $members[(int) $team->leader->id] = $team->leader;
        }
        ksort($members);
        $memberList = array_values($members);
        if (count($memberList) < 2) {
            return redirect()->route('fairness.index', ['team_id' => $team->id])
                ->with('error', 'At least 2 team members are required to seed simulation demo data.');
        }

        // Map up to 4 roles (falls back cleanly if team has 2 or 3 members)
        $leader = $team->leader ?: $memberList[0];
        $m0 = $leader; // Well-rounded PM (high attendance + balanced tasks/peer)
        $m1 = $memberList[1] ?? $m0; // High hours + plausibility penalty + uniform rater in F17
        $m2 = $memberList[2] ?? $m1; // High peer + partial split/handover + 1 altered evidence
        $m3 = $memberList[3] ?? $m2; // Build-heavy AI/backend dev (high verified tasks + evidence, low attendance)
        $nowStr = date('Y-m-d H:i:s');

        $existingTasks = Task::where('team_id', '=', (int) $team->id)->get();
        $findOrCreateTask = function (string $title, array $attrs) use (&$existingTasks, $team): Task {
            foreach ($existingTasks as $t) {
                if ((string) $t->title === $title) {
                    return $t;
                }
            }
            $created = Task::create(array_merge(['team_id' => (int) $team->id, 'title' => $title], $attrs));
            $existingTasks->push($created);
            return $created;
        };

        // 1. F6/F7 Verified & Pending Tasks (+ F9 Shared Split & F10 Handover)
        foreach ($existingTasks as $t) {
            if ((int) $t->assignee_id === (int) $m3->id && $t->status !== Task::STATUS_DONE) {
                $t->update([
                    'status' => Task::STATUS_DONE,
                    'verified_by' => (int) $m0->id !== (int) $m3->id ? (int) $m0->id : (int) $m1->id,
                    'verified_at' => $nowStr,
                ]);
            }
        }

        $mlTask = $findOrCreateTask('Isolation Forest ML Anomaly Detector (F17 Demo)', [
            'assignee_id' => (int) $m3->id,
            'description' => 'Scikit-learn IsolationForest scoring engine for peer evaluations.',
            'difficulty_weight' => 5,
            'status' => Task::STATUS_DONE,
            'verified_by' => (int) $m0->id !== (int) $m3->id ? (int) $m0->id : (int) $m1->id,
            'verified_at' => $nowStr,
        ]);

        $splitTask = $findOrCreateTask('Joint Integration & QA Split (F9 Demo)', [
            'assignee_id' => (int) $m0->id,
            'description' => 'Joint end-to-end verification across controllers.',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => (int) $m1->id !== (int) $m0->id ? (int) $m1->id : (int) $m2->id,
            'verified_at' => $nowStr,
        ]);

        if ((int) $m0->id !== (int) $m2->id && ContributionSplit::where('task_id', '=', (int) $splitTask->id)->count() === 0) {
            ContributionSplit::create([
                'task_id' => (int) $splitTask->id,
                'user_id' => (int) $m0->id,
                'declared_percent' => 50,
                'status' => ContributionSplit::STATUS_CONFIRMED,
                'confirmed_by' => (int) $m2->id,
                'confirmed_at' => $nowStr,
            ]);
            ContributionSplit::create([
                'task_id' => (int) $splitTask->id,
                'user_id' => (int) $m2->id,
                'declared_percent' => 50,
                'status' => ContributionSplit::STATUS_CONFIRMED,
                'confirmed_by' => (int) $m0->id,
                'confirmed_at' => $nowStr,
            ]);
        }

        $handoverTask = $findOrCreateTask('Chart.js Fairness Analytics UI (F10/F18 Demo)', [
            'assignee_id' => (int) $m3->id,
            'description' => 'UI started by teammate and handed over for full integration.',
            'difficulty_weight' => 4,
            'status' => Task::STATUS_DONE,
            'verified_by' => (int) $m1->id !== (int) $m3->id ? (int) $m1->id : (int) $m0->id,
            'verified_at' => $nowStr,
        ]);

        $handoverFromId = (int) $m2->id !== (int) $m3->id ? (int) $m2->id : (int) $m1->id;
        if ($handoverFromId !== (int) $m3->id && TaskHandover::where('task_id', '=', (int) $handoverTask->id)->count() === 0) {
            TaskHandover::create([
                'task_id' => (int) $handoverTask->id,
                'from_user_id' => $handoverFromId,
                'to_user_id' => (int) $m3->id,
                'percent_done' => 25,
                'handover_note' => 'Completed wireframe layout & Chart.js mockups before handoff.',
                'created_at' => $nowStr,
            ]);
        }

        $findOrCreateTask('Final Presentation Polish (Pending Demo)', [
            'assignee_id' => (int) $m2->id,
            'description' => 'Pending teammate verification (does not earn verified task credit yet).',
            'difficulty_weight' => 3,
            'status' => Task::STATUS_IN_REVIEW,
        ]);

        // 2. F11 Valid & Altered Evidence Files
        $seedEvidence = [
            [(int) $mlTask->id, (int) $m3->id, 'integrity_ml.py', false],
            [(int) $mlTask->id, (int) $m3->id, 'synthetic_benchmark_v2.csv', false],
            [(int) $handoverTask->id, (int) $m3->id, 'fairness_charts_spec.pdf', false],
            [(int) $splitTask->id, (int) $m0->id, 'integration_checklist.md', false],
            [(int) $splitTask->id, (int) $m2->id, 'ui_wireframes_v1.png', false],
            [(int) $handoverTask->id, (int) $m2->id, 'chart_draft_valid.png', false],
            [(int) $handoverTask->id, (int) $m2->id, 'corrupted_archive_demo.zip', true],
        ];
        foreach ($seedEvidence as [$eTaskId, $eUid, $eName, $eAltered]) {
            $exists = EvidenceFile::where('task_id', '=', $eTaskId)
                ->where('file_name', '=', $eName)
                ->exists();
            if (!$exists) {
                EvidenceFile::create([
                    'task_id' => $eTaskId,
                    'uploader_id' => $eUid,
                    'file_name' => $eName,
                    'file_path' => 'uploads/demo/' . $eTaskId . '/' . $eName,
                    'file_size_bytes' => 4096,
                    'mime_type' => 'application/octet-stream',
                    'version' => 1,
                    'sha256_hash' => hash('sha256', $eTaskId . ':' . $eName),
                    'notes' => $eAltered ? 'Simulated altered file excluded from F18 evidence score.' : 'Verified demo artifact.',
                    'is_altered' => $eAltered,
                ]);
            }
        }

        // 3. F12 Approved Time Logs + Plausibility Flag Demo
        $seedLogs = [
            [(int) $m0->id, (int) $splitTask->id, '2026-12-19 10:00:00', '2026-12-19 13:00:00', 180, 'Demo integration testing session', false, null],
            [(int) $m1->id, (int) $handoverTask->id, '2026-12-19 01:00:00', '2026-12-19 06:30:00', 330, 'Late-night bulk coding burst (Demo)', true, 'Logged 5.5h single burst outside commit timestamps'],
            [(int) $m2->id, (int) $splitTask->id, '2026-12-20 14:00:00', '2026-12-20 18:00:00', 240, 'Demo split verification & wireframes', false, null],
            [(int) $m3->id, (int) $mlTask->id, '2026-12-20 15:00:00', '2026-12-20 20:00:00', 300, 'Trained IsolationForest & FastAPI checks', false, null],
        ];
        foreach ($seedLogs as [$uId, $tId, $start, $end, $mins, $desc, $pFlag, $pReason]) {
            $exists = TimeLog::where('user_id', '=', $uId)->where('description', '=', $desc)->exists();
            if (!$exists) {
                TimeLog::create([
                    'user_id' => $uId,
                    'task_id' => $tId,
                    'start_time' => $start,
                    'end_time' => $end,
                    'duration_minutes' => $mins,
                    'description' => $desc,
                    'has_evidence' => true,
                    'status' => 'approved',
                    'approved_by' => (int) $m0->id,
                    'approved_at' => $nowStr,
                    'plausibility_flag' => $pFlag,
                    'plausibility_reason' => $pReason,
                ]);
            }
        }

        // 4. F13 Contrast Meeting Attendance (3 meetings so attendance spans 33% - 100%)
        $existingMeetings = Meeting::where('team_id', '=', (int) $team->id)->get();
        $findOrCreateMeeting = function (string $title, string $agenda, string $code) use (&$existingMeetings, $team): Meeting {
            foreach ($existingMeetings as $mt) {
                if ((string) $mt->title === $title) {
                    return $mt;
                }
            }
            $created = Meeting::create([
                'team_id' => (int) $team->id,
                'title' => $title,
                'agenda' => $agenda,
                'check_in_code' => $code,
                'code_expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
                'starts_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
            ]);
            $existingMeetings->push($created);
            return $created;
        };

        $mt2 = $findOrCreateMeeting('Sprint 2 Architecture Sync (Demo)', 'Review API and DB integrations.', 'SYNC02');
        $mt3 = $findOrCreateMeeting('Sprint 3 Fairness Calibration (Demo)', 'Calibrate ML thresholds & simulator.', 'SYNC03');

        $attPlans = [
            [(int) $mt2->id, (int) $m0->id, 'present'],
            [(int) $mt2->id, (int) $m2->id, 'present'],
            [(int) $mt2->id, (int) $m1->id, 'late'],
            [(int) $mt3->id, (int) $m0->id, 'present'],
            [(int) $mt3->id, (int) $m2->id, 'present'],
        ];
        foreach ($attPlans as [$mtId, $uId, $status]) {
            $exists = MeetingAttendance::where('meeting_id', '=', $mtId)->where('user_id', '=', $uId)->exists();
            if (!$exists) {
                MeetingAttendance::create([
                    'meeting_id' => $mtId,
                    'user_id' => $uId,
                    'check_in_time' => $nowStr,
                    'status' => $status,
                ]);
            }
        }

        // 5. F16 Peer Ratings + F17 ML Integrity Scan
        $round = PeerRound::where('course_id', '=', (int) $team->course_id)
            ->orderBy('round_number')
            ->first();
        if (!$round) {
            $round = PeerRound::create([
                'course_id' => (int) $team->course_id,
                'round_number' => 1,
                'title' => 'Mid-term Peer Evaluation Round 1',
                'opens_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
                'closes_at' => date('Y-m-d H:i:s', strtotime('+5 days')),
                'status' => PeerRound::STATUS_OPEN,
            ]);
        }

        if (PeerRating::where('round_id', '=', (int) $round->id)->count() === 0) {
            // Thoughtful constructive scores from m0, m2, m3 + suspicious uniform 5/5 from m1 (triggers F17 flag!)
            $ratingProfiles = [
                (int) $m0->id => [
                    (int) $m1->id => [3, 3, 3, 4],
                    (int) $m2->id => [5, 5, 5, 4],
                ],
                (int) $m1->id => [
                    (int) $m0->id => [5, 5, 5, 5],
                    (int) $m2->id => [5, 5, 5, 5],
                ],
                (int) $m2->id => [
                    (int) $m0->id => [4, 5, 5, 4],
                    (int) $m1->id => [3, 4, 3, 3],
                ],
            ];
            if ((int) $m3->id !== (int) $m2->id) {
                $ratingProfiles[(int) $m0->id][(int) $m3->id] = [4, 4, 4, 5];
                $ratingProfiles[(int) $m1->id][(int) $m3->id] = [5, 5, 5, 5];
                $ratingProfiles[(int) $m2->id][(int) $m3->id] = [4, 4, 3, 5];
                $ratingProfiles[(int) $m3->id] = [
                    (int) $m0->id => [4, 4, 5, 4],
                    (int) $m1->id => [3, 3, 4, 3],
                    (int) $m2->id => [5, 4, 5, 4],
                ];
            }

            foreach ($ratingProfiles as $raterId => $targets) {
                foreach ($targets as $rateeId => $scores) {
                    if ($raterId === $rateeId) {
                        continue;
                    }
                    PeerRating::create([
                        'round_id' => (int) $round->id,
                        'rater_id' => $raterId,
                        'ratee_id' => $rateeId,
                        'effort' => $scores[0],
                        'reliability' => $scores[1],
                        'communication' => $scores[2],
                        'quality' => $scores[3],
                        'submitted_at' => $nowStr,
                    ]);
                }
            }
        }

        $integrityService = new RatingIntegrityService();
        $scan = $integrityService->analyzeRound($round, (int) $activeUser->id);

        $calculator = new FairnessCalculator();
        $rows = $calculator->calculateForTeam($team, true);

        return redirect()->route('fairness.index', ['team_id' => $team->id])
            ->with('success', "Loaded rich F6–F17 demo data for {$team->name} (" . count($rows) . " members, {$scan['flags_count']} F17 flags detected). Try switching What-If presets to see live rank shifts!");
    }

    /**
     * F18 What-If Formula Weight Simulator:
     * Previews new weights cleanly WITHOUT modifying fairness_scores or courses rows.
     */
    public function simulate(Request $request): View|RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        $teams = $this->visibleTeams($activeUser);
        $teamId = (int) $request->input('team_id', 0);
        $selectedTeam = $teamId > 0 ? $teams->firstWhere('id', $teamId) : $teams->first();

        if (!$selectedTeam) {
            return redirect()->route('fairness.index')->with('error', 'Select a valid team to run the What-If simulator.');
        }

        $parsed = $this->parseWeightInputs($request);
        if (!empty($parsed['errors'])) {
            return redirect()->route('fairness.index', ['team_id' => $selectedTeam->id])
                ->withErrors($parsed['errors'])
                ->withInput();
        }

        $calculator = new FairnessCalculator();
        $data = $this->buildDashboardData(
            $activeUser,
            $teams,
            $selectedTeam,
            $calculator,
            $parsed['weights']
        );

        return view('fairness.index', $data);
    }

    /**
     * Instructor-only action to permanently commit What-If weights to Course::formula_weights,
     * write an audit log entry, and recalculate stored fairness_scores.
     */
    public function applyWeights(Request $request): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        if (!$this->isInstructor($activeUser)) {
            return redirect()->route('fairness.index')
                ->with('error', 'Only instructors can permanently update course fairness formula weights.');
        }

        $teamId = (int) $request->input('team_id', 0);
        $team = $teamId > 0 ? Team::with('course')->find($teamId) : Team::with('course')->first();
        if (!$team || !$team->course) {
            return redirect()->route('fairness.index')->with('error', 'Course or team not found.');
        }

        $parsed = $this->parseWeightInputs($request);
        if (!empty($parsed['errors'])) {
            return redirect()->route('fairness.index', ['team_id' => $team->id])
                ->withErrors($parsed['errors'])
                ->withInput();
        }

        $course = $team->course;
        $oldWeights = $course->formula_weights;
        $newWeights = $parsed['weights'];

        $course->update([
            'formula_weights' => $newWeights,
        ]);

        try {
            AuditLog::create([
                'actor_id' => (int) $activeUser->id,
                'action' => 'weights_updated',
                'entity_type' => 'Course',
                'entity_id' => (int) $course->id,
                'old_values' => is_string($oldWeights) ? $oldWeights : json_encode($oldWeights),
                'new_values' => json_encode($newWeights),
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            // Keep weight update resilient if audit logging fails
        }

        $calculator = new FairnessCalculator();
        $calculator->calculateForCourse((int) $course->id, true);

        return redirect()->route('fairness.index', ['team_id' => $team->id])
            ->with('success', "Course {$course->code} formula weights updated and fairness scores recalculated.");
    }

    /**
     * Validate 5 weights totaling 100 from form inputs (w_tasks .. w_attendance).
     *
     * @return array{weights: array<string, float>, errors: array<string, string>}
     */
    private function parseWeightInputs(Request $request): array
    {
        $weights = [];
        $errors = [];
        $sum = 0;

        foreach (FairnessCalculator::DEFAULT_WEIGHTS as $key => $default) {
            $raw = trim((string) $request->input('w_' . $key, ''));
            if ($raw === '' || !is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
                $errors['w_' . $key] = ucfirst(str_replace('_', ' ', $key)) . ' weight must be between 0 and 100.';
                $weights[$key] = (float) $default;
            } else {
                $weights[$key] = round((float) $raw, 2);
                $sum += $weights[$key];
            }
        }

        if (empty($errors) && abs($sum - 100.0) > 0.05) {
            $errors['weights'] = "Simulated formula weights must total 100%. Currently {$sum}%.";
        }

        return ['weights' => $weights, 'errors' => $errors];
    }
}
