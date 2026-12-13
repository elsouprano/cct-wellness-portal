<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\QuestionCategory;
use App\Models\QuestionItem;
use App\Models\QuestionItemCondition;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QuestionItemConditionSchemaTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $ay;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ay = AcademicYear::create([
            'label' => '2026-2027',
            'is_current' => true,
        ]);

        $this->admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_question_item_conditions_schema_and_same_category_ordering_constraints(): void
    {
        $this->assertTrue(Schema::hasTable('question_item_conditions'));
        $this->assertTrue(Schema::hasColumns('question_item_conditions', [
            'id',
            'question_category_id',
            'dependent_item_id',
            'parent_item_id',
            'group_index',
            'operator',
            'trigger_values',
        ]));

        $catA = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'cat_a',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $catB = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'cat_b',
            'display_order' => 2,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $catA->id, 'item_number' => 1, 'prompt' => 'Q1']);
        $q2 = QuestionItem::create(['question_category_id' => $catA->id, 'item_number' => 2, 'prompt' => 'Q2']);
        $qOther = QuestionItem::create(['question_category_id' => $catB->id, 'item_number' => 1, 'prompt' => 'Other Q1']);

        // Cross-category rejected
        try {
            QuestionItemCondition::create([
                'question_category_id' => $catA->id,
                'dependent_item_id' => $q2->id,
                'parent_item_id' => $qOther->id,
                'trigger_values' => ['Yes'],
            ]);
            $this->fail('Expected InvalidArgumentException for cross-category condition.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('same category', $e->getMessage());
        }

        // Self-reference rejected
        try {
            QuestionItemCondition::create([
                'question_category_id' => $catA->id,
                'dependent_item_id' => $q1->id,
                'parent_item_id' => $q1->id,
                'trigger_values' => ['Yes'],
            ]);
            $this->fail('Expected InvalidArgumentException for self-referencing condition.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('depend on itself', $e->getMessage());
        }

        // Forward reference (parent item_number >= dependent item_number) rejected
        try {
            QuestionItemCondition::create([
                'question_category_id' => $catA->id,
                'dependent_item_id' => $q1->id,
                'parent_item_id' => $q2->id,
                'trigger_values' => ['Yes'],
            ]);
            $this->fail('Expected InvalidArgumentException for backward condition.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('earlier question', $e->getMessage());
        }
    }

    public function test_parent_deletion_is_restricted_and_dependent_deletion_cascades(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'fk_test',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Parent']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Dependent 1']);
        $q3 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 3, 'prompt' => 'Dependent 2']);

        $cond2 = QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Yes'],
        ]);
        $cond3 = QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q3->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Yes'],
        ]);

        // Deleting parent while dependents exist is blocked by restrictOnDelete
        $this->expectException(QueryException::class);
        $q1->delete();
    }

    public function test_deleting_dependent_cascades_and_archiving_parent_is_blocked_until_dependents_resolved(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'archival_test',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Parent']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Dependent']);

        $cond = QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Yes'],
        ]);

        // Archiving parent while active dependent exists is blocked
        try {
            $q1->forceFill(['archived_at' => now()])->save();
            $this->fail('Expected InvalidArgumentException when archiving parent with active dependent.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Cannot archive a parent question', $e->getMessage());
        }

        // Deleting dependent cascades its own condition row, freeing parent
        $q2->delete();
        $this->assertDatabaseMissing('question_item_conditions', ['id' => $cond->id]);

        $q1->forceFill(['archived_at' => now()])->save();
        $this->assertNotNull($q1->fresh()->archived_at);
    }

    public function test_category_destroy_deletes_conditions_cleanly(): void
    {
        $category = QuestionCategory::create([
            'academic_year_id' => $this->ay->id,
            'year_level' => '1st',
            'name' => 'destroy_cat_with_conds',
            'display_order' => 1,
            'scale_type' => 'multiple_choice_unscored',
            'default_options' => ['Yes', 'No'],
        ]);

        $q1 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 1, 'prompt' => 'Parent']);
        $q2 = QuestionItem::create(['question_category_id' => $category->id, 'item_number' => 2, 'prompt' => 'Dependent']);

        $cond = QuestionItemCondition::create([
            'question_category_id' => $category->id,
            'dependent_item_id' => $q2->id,
            'parent_item_id' => $q1->id,
            'trigger_values' => ['Yes'],
        ]);

        $this->actingAs($this->admin)
            ->delete(route('question-bank.destroy', $category), ['confirm_password' => 'password'])
            ->assertRedirect(route('question-bank.index'));

        $this->assertDatabaseMissing('question_categories', ['id' => $category->id]);
        $this->assertDatabaseMissing('question_items', ['id' => $q1->id]);
        $this->assertDatabaseMissing('question_item_conditions', ['id' => $cond->id]);
    }
}
