<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('inventory_responses', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_responses', 'question_prompt')) {
                $table->text('question_prompt')->nullable()->after('response_value');
            }
            if (! Schema::hasColumn('inventory_responses', 'prompt_is_reconstructed')) {
                $table->boolean('prompt_is_reconstructed')->default(false)->after('question_prompt');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_responses', function (Blueprint $table) {
            $dropColumns = [];
            if (Schema::hasColumn('inventory_responses', 'prompt_is_reconstructed')) {
                $dropColumns[] = 'prompt_is_reconstructed';
            }
            if (Schema::hasColumn('inventory_responses', 'question_prompt')) {
                $dropColumns[] = 'question_prompt';
            }
            if (! empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
