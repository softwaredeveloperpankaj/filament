<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

class StudentRollNumberAllocator
{
    public const MAX_ROLL = 2147483647;

    public static function usesSection(?string $scope): bool
    {
        return $scope === 'section';
    }

    public static function scopeKey(object $student, ?string $scope): string
    {
        return hash('sha256', json_encode([
            (int) $student->branch_id,
            trim($student->academic_year),
            (int) $student->branch_class_id,
            self::usesSection($scope) ? (int) $student->section_id : null,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The caller holds the transaction through the student write.
     */
    public function assign(Student $student): void
    {
        if ($student->exists && $student->roll_no !== null && $student->roll_number_scope === self::scopeKey($student, 'class')) {
            return;
        }

        $connection = $student->getConnection();
        $scope = $connection->table('form_templates')->where('id', $student->form_template_id)
            ->value('rollno_generation_scope');
        $key = self::scopeKey($student, $scope);
        if ($student->exists && $student->roll_number_scope === $key && $student->roll_no !== null) {
            return;
        }

        $bySection = self::usesSection($scope);
        $start = $connection->table($bySection ? 'sections' : 'branch_classes')
            ->where('id', $bySection ? $student->section_id : $student->branch_class_id)
            ->value('starting_roll_no');

        $connection->table('student_roll_number_counters')->insertOrIgnore([
            'scope_key' => $key,
            'next_roll_no' => 1,
        ]);

        $counter = $connection->table('student_roll_number_counters')->where('scope_key', $key);
        $next = (int) (clone $counter)->lockForUpdate()->value('next_roll_no');

        if ($next === 1) {
            $last = $connection->table('students')->where('roll_number_scope', $key)
                ->orderByDesc('roll_no')->lockForUpdate()->value('roll_no');
            $next = (int) $last + 1;
        }

        $next = max($next, (int) $start, 1);

        if ($next > self::MAX_ROLL) {
            throw ValidationException::withMessages(['roll_no' => 'This roll number sequence has no numbers remaining.']);
        }

        $counter->update(['next_roll_no' => $next + 1]);
        $student->roll_number_scope = $key;
        $student->roll_no = $next;
    }

    public static function legacyAssignments(Connection $connection): Builder
    {
        return $connection->table('students')
            ->leftJoin('form_templates', 'form_templates.id', '=', 'students.form_template_id')
            ->whereNotNull('students.roll_no')
            ->select([
                'students.id', 'students.roll_no', 'students.branch_id', 'students.branch_class_id',
                'students.section_id', 'students.academic_year', 'form_templates.rollno_generation_scope',
            ]);
    }

    public static function audit(Connection $connection): iterable
    {
        $hasStoredScope = $connection->getSchemaBuilder()->hasColumn('students', 'roll_number_scope');
        $query = self::legacyAssignments($connection);
        if ($hasStoredScope) {
            $query->addSelect('students.roll_number_scope');
        }

        $seen = [];
        foreach ($query->lazyById(1000, 'students.id', 'id') as $student) {
            $roll = (string) $student->roll_no;
            if (! preg_match('/^[1-9][0-9]{0,9}$/D', $roll) || (int) $roll > self::MAX_ROLL) {
                yield "Student {$student->id} has an invalid roll number.";
                continue;
            }

            $scope = $student->roll_number_scope ?? self::scopeKey($student, $student->rollno_generation_scope);
            if (isset($seen[$scope][$roll])) {
                yield "Roll {$roll} is shared by students {$seen[$scope][$roll]} and {$student->id} in the same scope.";
                continue;
            }

            $seen[$scope][$roll] = $student->id;
        }
    }
}
