<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('meetings')) {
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
                $table->index(['team_id', 'starts_at']);
            });
        }

        if (!Schema::hasTable('meeting_attendances')) {
            Schema::create('meeting_attendances', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->dateTime('check_in_time');
                $table->string('status')->default('present');
                $table->timestamps();
                $table->unique(['meeting_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('meeting_action_items')) {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_action_items');
        Schema::dropIfExists('meeting_attendances');
        Schema::dropIfExists('meetings');
    }
};
