<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Services\StudentRollNumberAllocator;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StudentRollNumberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'roll_number_tests',
            'database.connections.roll_number_tests' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
        ]);

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });
        Schema::create('branch_classes', function (Blueprint $table) {
            $table->id();
            $table->integer('starting_roll_no');
        });
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->integer('starting_roll_no');
        });
        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->string('rollno_generation_scope');
        });

        DB::table('branches')->insert(['id' => 1, 'code' => 'TEST']);
        DB::table('branch_classes')->insert([
            ['id' => 1, 'starting_roll_no' => 9],
            ['id' => 2, 'starting_roll_no' => 20],
        ]);
        DB::table('sections')->insert([
            ['id' => 1, 'starting_roll_no' => 5],
            ['id' => 2, 'starting_roll_no' => 15],
        ]);
        DB::table('form_templates')->insert([
            ['id' => 1, 'rollno_generation_scope' => 'class'],
            ['id' => 2, 'rollno_generation_scope' => 'section'],
        ]);

        (require database_path('migrations/2026_07_20_155512_create_students_table.php'))->up();
    }

    public function test_numbers_survive_soft_delete_and_restore_and_are_not_renumbered_or_reused(): void
    {
        $this->migrateRollNumbers();

        $first = $this->createStudent('REG001');
        $second = $this->createStudent('REG002');
        $third = $this->createStudent('REG003');

        $this->assertSame([9, 10, 11], [$first->roll_no, $second->roll_no, $third->roll_no]);

        $second->delete();
        $this->assertSame(10, $second->refresh()->roll_no);
        $this->assertSame(11, $third->refresh()->roll_no);
        $this->assertSame(12, $this->createStudent('REG004')->roll_no);

        $second->restore();
        $this->assertSame(10, $second->refresh()->roll_no);
        $this->assertFalse($second->trashed());

        $second->forceDelete();
        $this->assertSame(13, $this->createStudent('REG005')->roll_no);
    }

    public function test_sections_are_scoped_by_class_and_year_and_transfers_allocate_in_the_destination(): void
    {
        $this->migrateRollNumbers();

        $first = $this->createStudent('REG001', ['form_template_id' => 2]);
        $second = $this->createStudent('REG002', ['form_template_id' => 2]);
        $otherClass = $this->createStudent('REG003', ['form_template_id' => 2, 'branch_class_id' => 2]);
        $otherYear = $this->createStudent('REG004', ['form_template_id' => 2, 'academic_year' => '2027-28']);

        $this->assertSame([5, 6, 5, 5], [$first->roll_no, $second->roll_no, $otherClass->roll_no, $otherYear->roll_no]);

        $first->update(['section_id' => 2]);
        $this->assertSame(15, $first->refresh()->roll_no);
        $this->assertSame(6, $second->refresh()->roll_no);

        $classStudent = $this->createStudent('REG005');
        $classStudent->update(['section_id' => 2]);
        $this->assertSame(9, $classStudent->refresh()->roll_no);
    }

    public function test_legacy_assignments_are_preserved_and_missing_numbers_are_allocated_on_restore(): void
    {
        $id = $this->insertLegacyStudent('REG001', '11');
        $deletedId = $this->insertLegacyStudent('REG002', null, now());
        $this->migrateRollNumbers();

        $this->assertSame(11, Student::findOrFail($id)->roll_no);
        $deleted = Student::withTrashed()->findOrFail($deletedId);
        $deleted->restore();

        $this->assertSame(12, $deleted->refresh()->roll_no);
        $this->assertFalse($deleted->trashed());
    }

    public function test_failed_legacy_restore_leaves_the_student_deleted(): void
    {
        $this->insertLegacyStudent('REG001', (string) StudentRollNumberAllocator::MAX_ROLL);
        $deletedId = $this->insertLegacyStudent('REG002', null, now());
        $this->migrateRollNumbers();

        $deleted = Student::withTrashed()->findOrFail($deletedId);

        try {
            $deleted->restore();
            $this->fail('Restoring with an exhausted sequence should fail.');
        } catch (ValidationException) {
            $this->assertTrue($deleted->refresh()->trashed());
            $this->assertNull($deleted->roll_no);
        }
    }

    public function test_a_failed_insert_rolls_back_the_counter(): void
    {
        $this->migrateRollNumbers();
        $this->createStudent('REG001');

        try {
            $this->createStudent('REG001');
            $this->fail('The duplicate registration number should fail.');
        } catch (QueryException) {
            $this->assertSame(10, $this->createStudent('REG002')->roll_no);
        }
    }

    public function test_migration_can_be_rolled_back_without_clearing_assigned_numbers(): void
    {
        $id = $this->insertLegacyStudent('REG001', '11');
        $migration = require database_path('migrations/2026_12_12_000001_add_student_roll_number_scopes.php');
        $migration->up();
        $migration->down();

        $this->assertSame('11', DB::table('students')->where('id', $id)->value('roll_no'));
        $this->assertFalse(Schema::hasColumn('students', 'roll_number_scope'));
        $this->assertFalse(Schema::hasTable('student_roll_number_counters'));
    }

    public function test_restore_reports_a_missing_roll_number_migration(): void
    {
        $id = $this->insertLegacyStudent('REG001', '10', now());
        $student = Student::withTrashed()->findOrFail($id);

        try {
            $student->restore();
            $this->fail('Restoring before the migration should fail.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('audit and migration', $exception->getMessage());
            $this->assertTrue($student->refresh()->trashed());
        }
    }

    public function test_audit_and_migration_detect_existing_conflicts_before_schema_changes(): void
    {
        $this->insertLegacyStudent('REG001', '10');
        $this->insertLegacyStudent('REG002', '10', now());
        $this->insertLegacyStudent('REG003', '001');

        $this->artisan('students:audit-roll-numbers')
            ->expectsOutput('Roll 10 is shared by students 1 and 2 in the same scope.')
            ->expectsOutput('Student 3 has an invalid roll number.')
            ->assertFailed();

        try {
            $this->migrateRollNumbers();
            $this->fail('Migrating conflicting assignments should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('students:audit-roll-numbers', $exception->getMessage());
            $this->assertFalse(Schema::hasColumn('students', 'roll_number_scope'));
        }
    }

    private function migrateRollNumbers(): void
    {
        (require database_path('migrations/2026_12_12_000001_add_student_roll_number_scopes.php'))->up();
    }

    private function createStudent(string $registration, array $overrides = []): Student
    {
        return Student::create(array_replace([
            'registration_number' => $registration,
            'branch_id' => 1,
            'branch_class_id' => 1,
            'section_id' => 1,
            'form_template_id' => 1,
            'academic_year' => '2026-27',
            'form_data' => [],
        ], $overrides));
    }

    private function insertLegacyStudent(string $registration, ?string $roll, $deletedAt = null): int
    {
        return DB::table('students')->insertGetId([
            'registration_number' => $registration,
            'branch_id' => 1,
            'branch_class_id' => 1,
            'section_id' => 1,
            'form_template_id' => 1,
            'academic_year' => '2026-27',
            'form_data' => '[]',
            'roll_no' => $roll,
            'deleted_at' => $deletedAt,
        ]);
    }
}
