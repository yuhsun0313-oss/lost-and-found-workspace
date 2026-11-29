<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('items') || !Schema::hasColumn('items', 'completed_at') || !Schema::hasColumn('items', 'completed_delete_deadline')) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("
                UPDATE items
                SET completed_delete_deadline = completed_at + INTERVAL '90 days'
                WHERE review_status = 'completed'
                  AND completed_at IS NOT NULL
            ");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
