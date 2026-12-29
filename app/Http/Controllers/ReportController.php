<?php

namespace App\Http\Controllers;

use App\Models\GradeSuggestion;
use App\Models\Team;
use App\Models\User;
use App\Services\GradeSuggestionService;
use App\Services\SimplePdfBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F20: Grade-Adjustment Suggestions, Override Workflow & PDF/CSV Reports (Member 4)
 */
class ReportController extends Controller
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

    private function visibleTeams(User $activeUser)
    {
        $allTeams = Team::with(['course', 'leader', 'members'])->orderBy('id')->get();
        if ($this->isInstructor($activeUser)) {
            return $allTeams;
        }

        $uid = (int) $activeUser->id;
        return $allTeams->filter(function (Team $team) use ($uid): bool {
            if ((int) $team->leader_id === $uid) {
                return true;
            }
            return $team->members && $team->members->contains('id', $uid);
        })->values();
    }

    /**
     * Gather synchronized report rows (F18 scores + F20 grade suggestions) for a team.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildTeamReportRows(Team $team, User $activeUser): array
    {
        $gradeService = new GradeSuggestionService();
        $rows = $gradeService->syncForTeam($team, $this->isInstructor($activeUser) ? (int) $activeUser->id : null);

        // Privacy rule: students see ONLY their own grade suggestion details when viewing individual grades,
        // while instructors see all team members and override controls.
        if (!$this->isInstructor($activeUser)) {
            $uid = (int) $activeUser->id;
            $rows = array_values(array_filter($rows, fn (array $item): bool => (int) $item['fairness']['user_id'] === $uid));
        }

        return $rows;
    }

    /**
     * F20 Dashboard: Grade Adjustment Suggestions & CSV/PDF Report Exports.
     */
    public function index(Request $request): View
    {
        $activeUser = $this->getActiveUser();
        $isInstructor = $this->isInstructor($activeUser);
        $teams = $this->visibleTeams($activeUser);

        $requestedTeamId = (int) $request->input('team_id', 0);
        $selectedTeam = $requestedTeamId > 0
            ? $teams->firstWhere('id', $requestedTeamId)
            : $teams->first();
        if (!$selectedTeam && $teams->isNotEmpty()) {
            $selectedTeam = $teams->first();
        }

        $reportRows = [];
        if ($selectedTeam) {
            $reportRows = $this->buildTeamReportRows($selectedTeam, $activeUser);
        }

        return view('reports.index', [
            'activeUser' => $activeUser,
            'isInstructor' => $isInstructor,
            'teams' => $teams,
            'selectedTeam' => $selectedTeam,
            'reportRows' => $reportRows,
        ]);
    }

    /**
     * Regenerate grade-adjustment suggestions cleanly from F18 fairness scores.
     */
    public function generate(Request $request): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        if (!$this->isInstructor($activeUser)) {
            return redirect()->route('reports.index')
                ->with('error', 'Only instructors can generate or refresh team grade-adjustment factors.');
        }

        $teamId = (int) $request->input('team_id', 0);
        $team = $teamId > 0 ? Team::with(['course', 'leader', 'members'])->find($teamId) : null;
        if (!$team) {
            return redirect()->route('reports.index')->with('error', 'Select a valid team first.');
        }

        $service = new GradeSuggestionService();
        $rows = $service->syncForTeam($team, (int) $activeUser->id);

        return redirect()->route('reports.index', ['team_id' => $team->id])
            ->with('success', 'Refreshed grade-adjustment suggestions for ' . $team->name . ' (' . count($rows) . ' members).');
    }

    /**
     * Accept or override an individual member's contribution grade factor.
     */
    public function updateGrade(Request $request, int $suggestionId): RedirectResponse
    {
        $activeUser = $this->getActiveUser();
        if (!$this->isInstructor($activeUser)) {
            return redirect()->route('reports.index')
                ->with('error', 'Only instructors can accept or override grade-adjustment factors.');
        }

        $suggestion = GradeSuggestion::find($suggestionId);
        if (!$suggestion) {
            return redirect()->route('reports.index')->with('error', 'Grade suggestion not found.');
        }

        $rawFactor = trim((string) $request->input('final_factor', ''));
        if ($rawFactor === '' || !is_numeric($rawFactor)) {
            return redirect()->route('reports.index', ['team_id' => $suggestion->team_id])
                ->withErrors(['final_factor' => 'Final grade factor must be a numeric value (e.g. 1.00).'])
                ->withInput();
        }

        $reason = $request->input('override_reason');
        $service = new GradeSuggestionService();

        try {
            $updated = $service->saveDecision(
                $suggestion,
                (float) $rawFactor,
                $reason !== null ? (string) $reason : null,
                (int) $activeUser->id
            );
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('reports.index', ['team_id' => $suggestion->team_id])
                ->withErrors(['override_reason' => $e->getMessage()])
                ->with('error', $e->getMessage())
                ->withInput();
        }

        $msg = $updated->is_overridden
            ? "Overridden final factor to " . number_format((float) $updated->final_factor, 2) . "x with recorded justification."
            : "Accepted suggested grade factor (" . number_format((float) $updated->final_factor, 2) . "x).";

        return redirect()->route('reports.index', ['team_id' => $updated->team_id])
            ->with('success', $msg);
    }

    /**
     * Export team or individual report as CSV matching exact on-screen metrics.
     */
    public function exportCsv(Request $request)
    {
        $activeUser = $this->getActiveUser();
        $teams = $this->visibleTeams($activeUser);
        $teamId = (int) $request->input('team_id', 0);
        $selectedTeam = $teamId > 0 ? $teams->firstWhere('id', $teamId) : $teams->first();

        if (!$selectedTeam) {
            return redirect()->route('reports.index')->with('error', 'Team not found or access denied.');
        }

        $reportRows = $this->buildTeamReportRows($selectedTeam, $activeUser);
        $requestedUserId = (int) $request->input('user_id', 0);
        if ($requestedUserId > 0) {
            if (!$this->isInstructor($activeUser) && $requestedUserId !== (int) $activeUser->id) {
                return redirect()->route('reports.index')->with('error', 'Access denied to another student\'s report.');
            }
            $reportRows = array_values(array_filter(
                $reportRows,
                fn (array $r): bool => (int) $r['fairness']['user_id'] === $requestedUserId
            ));
        }

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, [
            'Course',
            'Team',
            'Member Name',
            'Email',
            'Tasks Score',
            'Peer Score',
            'Hours Score',
            'Evidence Score',
            'Attendance Score',
            'Plausibility Deduction',
            'Total Fairness Score',
            'Suggested Factor',
            'Final Factor',
            'Overridden',
            'Override Reason',
        ]);

        foreach ($reportRows as $row) {
            $f = $row['fairness'];
            $s = $row['suggestion'];
            $u = $f['user'];

            fputcsv($fh, [
                $selectedTeam->course->code ?? ('Course #' . $selectedTeam->course_id),
                $selectedTeam->name,
                $u->name ?? ('User #' . $f['user_id']),
                $u->email ?? '',
                number_format((float) $f['task_score'], 2, '.', ''),
                number_format((float) $f['peer_score'], 2, '.', ''),
                number_format((float) $f['hours_score'], 2, '.', ''),
                number_format((float) $f['evidence_score'], 2, '.', ''),
                number_format((float) $f['attendance_score'], 2, '.', ''),
                number_format((float) $f['plausibility_deduction'], 2, '.', ''),
                number_format((float) $f['total_fairness_score'], 2, '.', ''),
                number_format((float) $s->suggested_factor, 2, '.', ''),
                number_format((float) $s->final_factor, 2, '.', ''),
                $s->is_overridden ? 'Yes' : 'No',
                (string) ($s->override_reason ?? ''),
            ]);
        }

        rewind($fh);
        $csvContent = (string) stream_get_contents($fh);
        fclose($fh);

        $suffix = $requestedUserId > 0 ? ('member_' . $requestedUserId) : ('team_' . $selectedTeam->id);
        $filename = 'fairshare_report_' . $suffix . '.csv';

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Export team or individual report as binary PDF matching exact on-screen metrics.
     */
    public function exportPdf(Request $request)
    {
        $activeUser = $this->getActiveUser();
        $teams = $this->visibleTeams($activeUser);
        $teamId = (int) $request->input('team_id', 0);
        $selectedTeam = $teamId > 0 ? $teams->firstWhere('id', $teamId) : $teams->first();

        if (!$selectedTeam) {
            return redirect()->route('reports.index')->with('error', 'Team not found or access denied.');
        }

        $reportRows = $this->buildTeamReportRows($selectedTeam, $activeUser);
        $requestedUserId = (int) $request->input('user_id', 0);
        if ($requestedUserId > 0) {
            if (!$this->isInstructor($activeUser) && $requestedUserId !== (int) $activeUser->id) {
                return redirect()->route('reports.index')->with('error', 'Access denied to another student\'s report.');
            }
            $reportRows = array_values(array_filter(
                $reportRows,
                fn (array $r): bool => (int) $r['fairness']['user_id'] === $requestedUserId
            ));
        }

        $courseCode = $selectedTeam->course->code ?? ('Course #' . $selectedTeam->course_id);
        $lines = [
            "Course: {$courseCode}   Team: {$selectedTeam->name}",
            "Generated: " . date('Y-m-d H:i:s') . "   Requested by: {$activeUser->name}",
            str_repeat('-', 92),
            sprintf(
                "%-18s | %5s %5s %5s %5s %5s | %5s | %6s | %6s | %5s",
                'Member',
                'Task',
                'Peer',
                'Hour',
                'Evid',
                'Att',
                'Pen',
                'Total',
                'Sugg',
                'Final'
            ),
            str_repeat('-', 92),
        ];

        foreach ($reportRows as $row) {
            $f = $row['fairness'];
            $s = $row['suggestion'];
            $name = substr((string) ($f['user']->name ?? ('User #' . $f['user_id'])), 0, 18);

            $lines[] = sprintf(
                "%-18s | %5.1f %5.1f %5.1f %5.1f %5.1f | %5.1f | %6.2f | %5.2fx | %5.2fx",
                $name,
                (float) $f['task_score'],
                (float) $f['peer_score'],
                (float) $f['hours_score'],
                (float) $f['evidence_score'],
                (float) $f['attendance_score'],
                (float) $f['plausibility_deduction'],
                (float) $f['total_fairness_score'],
                (float) $s->suggested_factor,
                (float) $s->final_factor
            );

            if ($s->is_overridden && $s->override_reason) {
                $lines[] = "   -> Override reason: " . $s->override_reason;
            }
        }

        $pdfBytes = SimplePdfBuilder::buildFromLines('FairShare F20 Fairness & Grade Report', $lines);
        $suffix = $requestedUserId > 0 ? ('member_' . $requestedUserId) : ('team_' . $selectedTeam->id);
        $filename = 'fairshare_report_' . $suffix . '.pdf';

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
