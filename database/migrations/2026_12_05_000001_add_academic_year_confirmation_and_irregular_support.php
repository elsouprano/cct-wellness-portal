<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'section')) {
                $table->string('section')->nullable()->change();
            }

            if (! Schema::hasColumn('users', 'is_irregular')) {
                $table->boolean('is_irregular')->default(false)->after('year_level_confirmed');
            }

            if (! Schema::hasColumn('users', 'inventory_year_level')) {
                $table->string('inventory_year_level', 16)->nullable()->after('is_irregular');
            }

            if (! Schema::hasColumn('users', 'confirmed_academic_year_id')) {
                $table->foreignId('confirmed_academic_year_id')
                    ->nullable()
                    ->after('needs_section_confirmation')
                    ->constrained('academic_years')
                    ->nullOnDelete();
            }
        });

        Schema::table('inventory_submissions', function (Blueprint $table) {
            if (! Schema::hasColumn('inventory_submissions', 'year_level')) {
                $table->string('year_level', 16)->nullable()->after('academic_year');
            }
        });

        // Backfill already-confirmed mid-year students so they are not re-prompted
        // until a new academic year is activated.
        $currentActiveYearId = DB::table('academic_years')
            ->where('is_current', true)
            ->value('id');

        if ($currentActiveYearId !== null) {
            DB::table('users')
                ->where('role', 'student')
                ->where('needs_section_confirmation', false)
                ->whereNotNull('year_level')
                ->whereNotNull('section')
                ->where('section', '!=', '')
                ->whereNull('confirmed_academic_year_id')
                ->update([
                    'confirmed_academic_year_id' => $currentActiveYearId,
                    'inventory_year_level' => DB::raw('year_level'),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('inventory_submissions', function (Blueprint $table) {
            if (Schema::hasColumn('inventory_submissions', 'year_level')) {
                $table->dropColumn('year_level');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'confirmed_academic_year_id')) {
                $table->dropConstrainedForeignId('confirmed_academic_year_id');
            }

            $dropCols = array_values(array_filter(
                ['inventory_year_level', 'is_irregular'],
                static fn (string $col): bool => Schema::hasColumn('users', $col)
            ));

            if ($dropCols !== []) {
                $table->dropColumn($dropCols);
            }
            // Note: `users.section` is intentionally kept nullable on rollback so
            // existing irregular student records with NULL section are not fabricated or broken.
        });
    }
};
