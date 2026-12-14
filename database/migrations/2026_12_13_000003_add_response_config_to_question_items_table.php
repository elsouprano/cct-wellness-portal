<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_items', function (Blueprint $table) {
            if (! Schema::hasColumn('question_items', 'response_config')) {
                $table->json('response_config')->nullable()->after('response_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('question_items', function (Blueprint $table) {
            if (Schema::hasColumn('question_items', 'response_config')) {
                $table->dropColumn('response_config');
            }
        });
    }
};
