<?php

namespace Database\Seeders;

use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MeetingAttendance;
use App\Models\Team;
use Illuminate\Database\Seeder;
use RuntimeException;

class MeetingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $team = Team::with(['leader', 'members'])->orderBy('id')->first();

        if (!$team) {
            throw new RuntimeException('No team exists. Load the base FairShare demo data before running MeetingDemoSeeder.');
        }

        $assignee = $team->members->first(
            fn ($member) => (int) $member->id !== (int) $team->leader_id
        ) ?? $team->leader ?? $team->members->first();

        $meeting = Meeting::updateOrCreate(
            [
                'team_id' => $team->id,
                'title' => 'F13 Attendance Check-in Demo',
            ],
            [
                'agenda' => 'Try member check-in with the displayed code, rotate the code as team leader, save minutes, and convert the action items into tasks.',
                'minutes' => null,
                'check_in_code' => 'F13DEMO',
                'code_expires_at' => now()->addDays(30),
                'starts_at' => now(),
                'ends_at' => null,
            ]
        );

        MeetingAttendance::query()
            ->where('meeting_id', $meeting->id)
            ->delete();

        MeetingActionItem::firstOrCreate(
            [
                'meeting_id' => $meeting->id,
                'item_description' => 'Review and update the database schema diagram',
            ],
            [
                'converted_task_id' => null,
                'assignee_id' => $assignee?->id,
                'due_date' => now()->addDays(3)->toDateString(),
            ]
        );

        MeetingActionItem::firstOrCreate(
            [
                'meeting_id' => $meeting->id,
                'item_description' => 'Prepare screenshots for the feature demonstration',
            ],
            [
                'converted_task_id' => null,
                'assignee_id' => $assignee?->id,
                'due_date' => now()->addDays(5)->toDateString(),
            ]
        );

        $this->command?->info("F13 demo meeting #{$meeting->id} is ready. Initial check-in code: F13DEMO");
    }
}
