<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('question_categories')
            ->whereRaw('LOWER(name) = ?', ['caq'])
            ->where(function ($query) {
                $query->whereNull('display_name')
                    ->orWhereRaw("TRIM(display_name) = ''")
                    ->orWhereRaw("UPPER(TRIM(display_name)) = 'CAQ'");
            })
            ->update(['display_name' => 'Cognitive Assessment Questionnaire (CAQ)']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Non-destructive: down does not wipe display names.
    }
};
