<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('question_parts')) {
            Schema::create('question_parts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('question_category_id')
                    ->constrained('question_categories')
                    ->cascadeOnDelete();
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->unsignedSmallInteger('display_order')->default(1);
                $table->timestamps();

                $table->index(['question_category_id', 'display_order'], 'idx_qp_cat_order');
            });
        }

        Schema::table('question_items', function (Blueprint $table) {
            if (! Schema::hasColumn('question_items', 'question_part_id')) {
                $table->foreignId('question_part_id')
                    ->nullable()
                    ->after('question_subcategory_id')
                    ->constrained('question_parts')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('question_items', function (Blueprint $table) {
            if (Schema::hasColumn('question_items', 'question_part_id')) {
                $table->dropForeign(['question_part_id']);
                $table->dropColumn('question_part_id');
            }
        });

        Schema::dropIfExists('question_parts');
    }
};
