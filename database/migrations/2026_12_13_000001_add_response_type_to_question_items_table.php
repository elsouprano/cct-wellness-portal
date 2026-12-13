<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_items', function (Blueprint $table) {
            if (! Schema::hasColumn('question_items', 'response_type')) {
                $table->string('response_type', 32)->nullable()->after('options');
            }
        });
    }

    public function down(): void
    {
        Schema::table('question_items', function (Blueprint $table) {
            if (Schema::hasColumn('question_items', 'response_type')) {
                $table->dropColumn('response_type');
            }
        });
    }
};
