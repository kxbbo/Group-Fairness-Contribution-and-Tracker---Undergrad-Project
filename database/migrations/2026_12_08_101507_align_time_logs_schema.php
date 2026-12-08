<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('time_logs')) {
            return;
        }

        if (Schema::hasColumn('time_logs', 'minutes')
            && !Schema::hasColumn('time_logs', 'duration_minutes')) {
            Schema::table('time_logs', function (Blueprint $table): void {
                $table->renameColumn('minutes', 'duration_minutes');
            });
        }

        if (Schema::hasColumn('time_logs', 'work_description')
            && !Schema::hasColumn('time_logs', 'description')) {
            Schema::table('time_logs', function (Blueprint $table): void {
                $table->renameColumn('work_description', 'description');
            });
        }

        if (!Schema::hasColumn('time_logs', 'has_evidence')) {
            Schema::table('time_logs', function (Blueprint $table): void {
                $table->boolean('has_evidence')->default(false);
            });
        }

        if (!Schema::hasColumn('time_logs', 'status')) {
            Schema::table('time_logs', function (Blueprint $table): void {
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            });

            DB::table('time_logs')
                ->whereNotNull('approved_by')
                ->update(['status' => 'approved']);
        }

        Schema::table('time_logs', function (Blueprint $table): void {
            if (!Schema::hasColumn('time_logs', 'approved_at')) {
                $table->dateTime('approved_at')->nullable();
            }

            if (!Schema::hasColumn('time_logs', 'plausibility_flag')) {
                $table->boolean('plausibility_flag')->default(false);
            }

            if (!Schema::hasColumn('time_logs', 'plausibility_reason')) {
                $table->string('plausibility_reason')->nullable();
            }
        });

        $this->makeTaskForeignKeyNullable();
    }

    public function down(): void
    {
        // Keep upgraded columns to avoid discarding logged-time data on rollback.
    }

    private function makeTaskForeignKeyNullable(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $column = DB::selectOne(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['time_logs', 'task_id']
        );
        $foreignKey = DB::selectOne(
            'SELECT k.CONSTRAINT_NAME, r.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
              AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             WHERE k.TABLE_SCHEMA = DATABASE()
               AND k.TABLE_NAME = ?
               AND k.COLUMN_NAME = ?
               AND k.REFERENCED_TABLE_NAME = ?',
            ['time_logs', 'task_id', 'tasks']
        );

        if (($column->IS_NULLABLE ?? 'NO') === 'YES'
            && ($foreignKey->DELETE_RULE ?? null) === 'SET NULL') {
            return;
        }

        if ($foreignKey) {
            Schema::table('time_logs', function (Blueprint $table) use ($foreignKey): void {
                $table->dropForeign($foreignKey->CONSTRAINT_NAME);
            });
        }

        Schema::table('time_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('task_id')->nullable()->change();
            $table->foreign('task_id', 'fk_time_logs_task')
                ->references('id')
                ->on('tasks')
                ->nullOnDelete();
        });
    }
};
