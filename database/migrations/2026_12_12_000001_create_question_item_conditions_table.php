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
        Schema::create('question_item_conditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_category_id')
                ->constrained('question_categories')
                ->cascadeOnDelete();
            $table->foreignId('dependent_item_id')
                ->constrained('question_items')
                ->cascadeOnDelete();
            $table->foreignId('parent_item_id')
                ->constrained('question_items')
                ->restrictOnDelete();
            $table->unsignedSmallInteger('group_index')->default(0);
            $table->string('operator', 32)->default('in');
            $table->json('trigger_values');
            $table->timestamps();

            $table->unique(
                ['dependent_item_id', 'group_index', 'parent_item_id'],
                'uq_qic_dep_grp_parent'
            );
            $table->index(
                ['question_category_id', 'dependent_item_id', 'group_index'],
                'idx_qic_cat_dep_grp'
            );
            $table->index('parent_item_id', 'idx_qic_parent');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('question_item_conditions');
    }
};
