<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ConcernController;
use App\Http\Controllers\ContributionSplitController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\FairnessController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\PeerRatingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskHandoverController;
use App\Http\Controllers\TaskVerificationController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TimeLogController;
use App\Http\Controllers\WorkloadController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CharterController;
use App\Http\Controllers\SkillProfileController;
use App\Http\Controllers\TeamSuggestionController;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('home');
})->name('home');

// Simulated user switch for testing role and task rules
Route::post('/switch-user', [TaskController::class, 'switchUser'])->name('user.switch');

// Feature 1: Course and Fairness-Formula Setup (Member 1)
Route::get('/courses', [CourseController::class, 'index'])->name('courses.index');
Route::get('/courses/create', [CourseController::class, 'create'])->name('courses.create');
Route::post('/courses', [CourseController::class, 'store'])->name('courses.store');
Route::get('/courses/{id}/edit', [CourseController::class, 'edit'])->name('courses.edit');
Route::put('/courses/{id}', [CourseController::class, 'update'])->name('courses.update');

// Feature 2: Team Formation and Management (Member 1)
Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
Route::get('/teams/create', [TeamController::class, 'create'])->name('teams.create');
Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
Route::post('/teams/join', [TeamController::class, 'join'])->name('teams.join');
Route::get('/teams/{teamId}', [TeamController::class, 'show'])->whereNumber('teamId')->name('teams.show');
Route::post('/teams/{teamId}/members', [TeamController::class, 'assign'])->whereNumber('teamId')->name('teams.assign');
Route::post('/teams/{teamId}/remove', [TeamController::class, 'remove'])->whereNumber('teamId')->name('teams.remove');
Route::post('/teams/{teamId}/leader', [TeamController::class, 'leader'])->whereNumber('teamId')->name('teams.leader');
Route::post('/teams/{teamId}/transfer', [TeamController::class, 'transfer'])->whereNumber('teamId')->name('teams.transfer');
Route::post('/teams/{teamId}/lock', [TeamController::class, 'lock'])->whereNumber('teamId')->name('teams.lock');
Route::post('/teams/{teamId}/unlock', [TeamController::class, 'unlock'])->whereNumber('teamId')->name('teams.unlock');
// Feature 3: Digital Team Charter (Member 1)
Route::get('/charters',
    [CharterController::class, 'index'])
    ->name('charters.index');

Route::get('/teams/{teamId}/charter',
    [CharterController::class, 'show'])
    ->whereNumber('teamId')->name('charters.show');

Route::post('/teams/{teamId}/charter',
    [CharterController::class, 'save'])
    ->whereNumber('teamId')->name('charters.save');

Route::post('/teams/{teamId}/charter/accept',
    [CharterController::class, 'accept'])
    ->whereNumber('teamId')->name('charters.accept');

// F4: Skill-Based Team Suggestion

Route::get('/profile/skills', [SkillProfileController::class, 'edit'])
    ->name('skills.edit');

Route::post('/profile/skills', [SkillProfileController::class, 'update'])
    ->name('skills.update');

Route::get('/suggestions', [TeamSuggestionController::class, 'index'])
    ->name('suggestions.index');

Route::post('/suggestions/generate', [TeamSuggestionController::class, 'generate'])
    ->name('suggestions.generate');

Route::post('/suggestions/adjust', [TeamSuggestionController::class, 'adjust'])
    ->name('suggestions.adjust');

Route::post('/suggestions/accept', [TeamSuggestionController::class, 'accept'])
    ->name('suggestions.accept');
// Feature 11: Evidence Vault
Route::prefix('evidence')->name('evidence.')->group(function () {
    Route::get('/', [EvidenceController::class, 'tasks'])->name('tasks');
    Route::get('/tasks', [EvidenceController::class, 'tasks'])->name('tasks.list');
    Route::get('/{taskId}', [EvidenceController::class, 'index'])->whereNumber('taskId')->name('index');
    Route::get('/{taskId}/create', [EvidenceController::class, 'create'])->whereNumber('taskId')->name('create');
    Route::post('/{taskId}', [EvidenceController::class, 'store'])->whereNumber('taskId')->name('store');
    Route::delete('/{taskId}/{id}', [EvidenceController::class, 'destroy'])
        ->whereNumber('taskId')->whereNumber('id')->name('destroy');
    Route::get('/{taskId}/{id}/download', [EvidenceController::class, 'download'])
        ->whereNumber('taskId')->whereNumber('id')->name('download');
});

// Feature 6: Weighted Task Management
Route::get('/tasks', [TaskController::class, 'teams'])->name('tasks.teams');
Route::get('/teams/{teamId}/tasks', [TaskController::class, 'index'])->name('tasks.index');
Route::get('/teams/{teamId}/tasks/create', [TaskController::class, 'create'])->name('tasks.create');
Route::post('/teams/{teamId}/tasks', [TaskController::class, 'store'])->name('tasks.store');
Route::get('/tasks/{id}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
Route::put('/tasks/{id}', [TaskController::class, 'update'])->name('tasks.update');
Route::patch('/tasks/{id}/status', [TaskController::class, 'updateStatus'])->name('tasks.updateStatus');
Route::delete('/tasks/{id}', [TaskController::class, 'destroy'])->name('tasks.destroy');

// Feature 7: Peer-Verified Completion
Route::get('/verifications', [TaskVerificationController::class, 'teams'])->name('verifications.teams');
Route::get('/teams/{teamId}/verifications', [TaskVerificationController::class, 'index'])->name('verifications.index');
Route::post('/tasks/{id}/verify', [TaskVerificationController::class, 'verify'])->name('verifications.verify');
Route::post('/tasks/{id}/return', [TaskVerificationController::class, 'returnTask'])->name('verifications.return');

// Feature 8: Workload Balance Advisor
Route::get('/workload', [WorkloadController::class, 'teams'])->name('workload.teams');
Route::get('/teams/{teamId}/workload', [WorkloadController::class, 'index'])->name('workload.index');
Route::post('/teams/{teamId}/workload/thresholds', [WorkloadController::class, 'updateThresholds'])->name('workload.thresholds');

// Feature 9: Shared-Task Contribution Split
Route::get('/splits', [ContributionSplitController::class, 'teams'])->name('splits.teams');
Route::get('/teams/{teamId}/splits', [ContributionSplitController::class, 'index'])->name('splits.index');
Route::post('/tasks/{id}/splits', [ContributionSplitController::class, 'declareSplit'])->name('splits.declare');
Route::post('/tasks/{id}/splits/confirm', [ContributionSplitController::class, 'confirm'])->name('splits.confirm');
Route::post('/tasks/{id}/splits/dispute', [ContributionSplitController::class, 'dispute'])->name('splits.dispute');

// Feature 10: Handover Credit Log
Route::get('/handovers', [TaskHandoverController::class, 'teams'])->name('handovers.teams');
Route::get('/teams/{teamId}/handovers', [TaskHandoverController::class, 'index'])->name('handovers.index');
Route::post('/tasks/{id}/handover', [TaskHandoverController::class, 'store'])->name('handovers.store');

// Feature 16 & 17: Anonymous Peer Evaluation Rounds & AI Integrity Checks (Member 4)
Route::prefix('evaluations')->name('evaluations.')->group(function () {
    Route::get('/', [PeerRatingController::class, 'index'])->name('index');
    Route::post('/rounds', [PeerRatingController::class, 'storeRound'])->name('storeRound');
    Route::post('/seed-demo', [PeerRatingController::class, 'seedDemoRatings'])->name('seedDemo');
    Route::post('/reset-demo', [PeerRatingController::class, 'resetDemoRatings'])->name('resetDemo');
    Route::post('/flags/{flagId}/review', [PeerRatingController::class, 'reviewFlag'])->whereNumber('flagId')->name('reviewFlag');
    Route::get('/{roundId}', [PeerRatingController::class, 'create'])->whereNumber('roundId')->name('create');
    Route::post('/{roundId}', [PeerRatingController::class, 'store'])->whereNumber('roundId')->name('store');
    Route::get('/{roundId}/receipt', [PeerRatingController::class, 'show'])->whereNumber('roundId')->name('show');
    Route::post('/{roundId}/status', [PeerRatingController::class, 'toggleStatus'])->whereNumber('roundId')->name('toggleStatus');
    Route::post('/{roundId}/check-integrity', [PeerRatingController::class, 'checkIntegrity'])->whereNumber('roundId')->name('checkIntegrity');
});

// Feature 18: Explainable Fairness Score Breakdown & What-If Simulator (Member 4)
Route::prefix('fairness')->name('fairness.')->group(function () {
    Route::get('/', [FairnessController::class, 'index'])->name('index');
    Route::post('/seed-demo', [FairnessController::class, 'seedDemo'])->name('seedDemo');
    Route::post('/recalculate', [FairnessController::class, 'recalculate'])->name('recalculate');
    Route::post('/simulate', [FairnessController::class, 'simulate'])->name('simulate');
    Route::post('/apply-weights', [FairnessController::class, 'applyWeights'])->name('applyWeights');
});

// Feature 19: Confidential Student Concerns & Feature 20: Grade-Adjustment Suggestions & Reports (Member 4)
Route::prefix('reports')->name('reports.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::post('/generate-grades', [ReportController::class, 'generate'])->name('generate');
    Route::post('/grade-suggestions/{suggestionId}', [ReportController::class, 'updateGrade'])->whereNumber('suggestionId')->name('updateGrade');
    Route::get('/export/csv', [ReportController::class, 'exportCsv'])->name('exportCsv');
    Route::get('/export/pdf', [ReportController::class, 'exportPdf'])->name('exportPdf');
});

Route::prefix('concerns')->name('concerns.')->group(function () {
    Route::get('/', [ConcernController::class, 'index'])->name('index');
    Route::post('/', [ConcernController::class, 'store'])->name('store');
    Route::post('/{concernId}/respond', [ConcernController::class, 'respond'])->whereNumber('concernId')->name('respond');
});

Route::get('/login', [AuthController::class, 'create'])->name('login');
Route::post('/login', [AuthController::class, 'store'])->name('login.store');
Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/time-logs', [TimeLogController::class, 'index'])->name('time-logs.index');
    Route::get('/time-logs/create', [TimeLogController::class, 'create'])->name('time-logs.create');
    Route::post('/time-logs', [TimeLogController::class, 'store'])->name('time-logs.store');
    Route::post('/time-logs/{timeLog}/approve', [TimeLogController::class, 'approve'])
        ->name('time-logs.approve');

    // Feature 13: Meeting Attendance and Action Items
    Route::get('/meetings', [MeetingController::class, 'teams'])->name('meetings.teams');
    Route::get('/teams/{teamId}/meetings', [MeetingController::class, 'index'])->name('meetings.index');
    Route::get('/teams/{teamId}/meetings/create', [MeetingController::class, 'create'])->name('meetings.create');
    Route::post('/teams/{teamId}/meetings', [MeetingController::class, 'store'])->name('meetings.store');
    Route::get('/meetings/{meetingId}', [MeetingController::class, 'show'])->name('meetings.show');
    Route::post('/meetings/{meetingId}/rotate-code', [MeetingController::class, 'rotateCode'])->name('meetings.rotateCode');
    Route::post('/meetings/{meetingId}/check-in', [MeetingController::class, 'checkIn'])->name('meetings.checkIn');
    Route::put('/meetings/{meetingId}/minutes', [MeetingController::class, 'updateMinutes'])->name('meetings.minutes');
    Route::post('/meetings/{meetingId}/action-items', [MeetingController::class, 'storeActionItem'])->name('meetings.actionItems.store');
    Route::post('/meetings/{meetingId}/action-items/{actionItemId}/convert', [MeetingController::class, 'convertActionItem'])
        ->name('meetings.actionItems.convert');

    // Feature 5: Team Pulse Dashboard (Member 1)
    Route::get('/pulse', [DashboardController::class, 'index'])->name('pulse.teams');
    Route::get('/pulse/{teamId}', [DashboardController::class, 'show'])->name('pulse.show');

    // Features 14 and 15: Contribution Analytics and Last-Minute Rush Detector
    Route::get('/analytics', [AnalyticsController::class, 'teams'])->name('analytics.teams');
    Route::get('/teams/{teamId}/analytics', [AnalyticsController::class, 'show'])->name('analytics.show');
    Route::get('/rush', [AnalyticsController::class, 'rushTeams'])->name('rush.teams');
    Route::get('/teams/{teamId}/rush', [AnalyticsController::class, 'rushShow'])->name('rush.show');
});
