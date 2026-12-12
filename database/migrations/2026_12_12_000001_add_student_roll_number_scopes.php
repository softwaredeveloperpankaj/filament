<?php

use App\Services\StudentRollNumberAllocator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection($this->getConnection());

        foreach (StudentRollNumberAllocator::audit($connection) as $issue) {
            throw new RuntimeException($issue . ' Run php artisan students:audit-roll-numbers for the full report.');
        }

        $schema = $connection->getSchemaBuilder();
        $schema->table('students', function (Blueprint $table) {
            $table->unsignedInteger('roll_no')->nullable()->change();
            $table->char('roll_number_scope', 64)->nullable();
        });

        foreach (StudentRollNumberAllocator::legacyAssignments($connection)->lazyById(1000, 'students.id', 'id') as $student) {
            $connection->table('students')->where('id', $student->id)->update([
                'roll_number_scope' => StudentRollNumberAllocator::scopeKey($student, $student->rollno_generation_scope),
            ]);
        }

        $schema->table('students', function (Blueprint $table) {
            $table->unique(['roll_number_scope', 'roll_no'], 'students_roll_scope_unique');
        });

        $schema->create('student_roll_number_counters', function (Blueprint $table) {
            $table->char('scope_key', 64)->primary();
            $table->unsignedBigInteger('next_roll_no');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->dropIfExists('student_roll_number_counters');
        $schema->table('students', function (Blueprint $table) {
            $table->dropUnique('students_roll_scope_unique');
            $table->dropColumn('roll_number_scope');
            $table->string('roll_no')->nullable()->change();
        });
    }
};
