<?php

namespace App\Services;

use App\Models\FormTemplate;
use App\Models\Student;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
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

    private const NAME_FIELDS = [
        'full' => ['student_name', 'student_full_name', 'full_name'],
        'first' => ['student_first_name', 'first_name'],
        'middle' => ['student_middle_name', 'middle_name'],
        'last' => ['student_last_name', 'last_name', 'surname'],
        'fallback' => ['name'],
    ];

    public static function isNameField(string $key, string $label): bool
    {
        $keys = array_merge(...array_values(self::NAME_FIELDS));

        return in_array($key, $keys, true) || in_array(Str::slug($label, '_'), $keys, true);
    }

    public static function name(array $data, array $aliases = []): string
    {
        $read = static function (string ...$keys) use ($data, $aliases): string {
            foreach ($keys as $key) {
                foreach ([$aliases[$key] ?? $key, $key] as $field) {
                    $value = $data[$field] ?? null;
                    if (is_string($value) && ($value = trim(preg_replace('/\s+/u', ' ', $value))) !== '') {
                        return $value;
                    }
                }
            }

            return '';
        };

        return $read(...self::NAME_FIELDS['full']) ?: implode(' ', array_filter([
            $read(...self::NAME_FIELDS['first']),
            $read(...self::NAME_FIELDS['middle']),
            $read(...self::NAME_FIELDS['last']),
        ])) ?: $read(...self::NAME_FIELDS['fallback']);
    }

    private function aliases(Connection $db, array $ids): array
    {
        if (! $db->getSchemaBuilder()->hasTable('form_template_versions')) {
            return [];
        }

        $aliases = [];
        $templates = FormTemplate::on($db->getName())
            ->with('activeVersion.sections.fields')->whereKey($ids)->get();
        foreach ($templates as $template) {
            foreach ($template->activeVersion?->sections ?? [] as $section) {
                if (! $section->is_active) {
                    continue;
                }
                foreach ($section->fields as $field) {
                    if (! $field->is_active) {
                        continue;
                    }
                    $label = Str::slug($field->label, '_');
                    $aliases[$template->id][$label] = $field->field_key ?: $label;
                }
            }
        }

        return $aliases;
    }

    private function ordered(Connection $db, array $rows): array
    {
        $aliases = $this->aliases($db, array_unique(array_column($rows, 'form_template_id')));
        $collator = class_exists(\Collator::class) ? new \Collator('root') : null;
        $collator?->setStrength(\Collator::SECONDARY);
        foreach ($rows as $row) {
            $name = self::name(json_decode($row->form_data, true) ?: [], $aliases[$row->form_template_id] ?? []);
            $row->missing = $name === '';
            $row->sortKey = $collator?->getSortKey($name) ?? mb_strtolower($name);
        }
        usort($rows, static fn ($a, $b) => ($a->missing <=> $b->missing)
            ?: strcmp($a->sortKey, $b->sortKey) ?: ($a->id <=> $b->id));

        return $rows;
    }

    private function start(Connection $db, object $row): int
    {
        $section = self::usesSection($row->rollno_generation_scope);

        return max(1, (int) $db->table($section ? 'sections' : 'branch_classes')
            ->where('id', $section ? $row->section_id : $row->branch_class_id)->value('starting_roll_no'));
    }

    private function members(Connection $db, object $placement): Builder
    {
        return $db->table('students as s')->leftJoin('form_templates as t', 't.id', '=', 's.form_template_id')
            ->where('s.branch_id', $placement->branch_id)
            ->where('s.branch_class_id', $placement->branch_class_id)
            ->whereRaw('TRIM(s.academic_year) = ?', [trim($placement->academic_year)])
            ->select('s.id', 's.branch_id', 's.branch_class_id', 's.section_id', 's.academic_year',
                's.form_template_id', 's.form_data', 's.roll_number_scope', 's.roll_no', 's.deleted_at', 't.rollno_generation_scope');
    }

    public function previewRollNumber(array $data, ?Student $student = null): ?int
    {
        foreach (['branch_id', 'branch_class_id', 'section_id', 'academic_year', 'form_template_id'] as $key) {
            if (blank($data[$key] ?? null) || ! is_scalar($data[$key])) {
                return null;
            }
        }
        $db = ($student ?? new Student)->getConnection();
        $candidate = (object) $data;
        $candidate->id = $student?->id ?? PHP_INT_MAX;
        $candidate->form_data = json_encode($data['form_data'] ?? [], JSON_THROW_ON_ERROR);
        $candidate->rollno_generation_scope = $db->table('form_templates')->where('id', $candidate->form_template_id)->value('rollno_generation_scope');
        $key = self::scopeKey($candidate, $candidate->rollno_generation_scope);
        $rows = $this->members($db, $candidate)->whereNull('s.deleted_at')->where('s.id', '!=', $candidate->id)
            ->get()->filter(fn ($row) => self::scopeKey($row, $row->rollno_generation_scope) === $key)->all();
        $rows[] = $candidate;

        return $this->start($db, $candidate) + array_search($candidate, $this->ordered($db, $rows), true);
    }

    // Branch rows also serialize empty groups and registration generation.
    public function lock(Connection $db, array $branches): void
    {
        $db->table('branches')->whereIn('id', $branches)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function rebuild(Connection $db, array|Collection $placements): void
    {
        $classes = [];
        $affected = [];
        foreach ($placements as $item) {
            if ($item instanceof Student) {
                $scope = $db->table('form_templates')->where('id', $item->form_template_id)->sharedLock()->value('rollno_generation_scope');
                $affected[self::scopeKey($item, $scope)] = true;
            }
        }
        foreach ($placements as $placement) {
            $classes[self::scopeKey($placement, 'class')] = $placement;
        }
        ksort($classes);
        foreach ($classes as $placement) {
            $groups = [];
            $release = [];
            $changes = [];
            foreach ($this->members($db, $placement)->lockForUpdate()->get() as $row) {
                if ($row->deleted_at !== null) {
                    if ($row->roll_number_scope !== null) {
                        $release[] = $row->id;
                    }

                    continue;
                }
                $groups[self::scopeKey($row, $row->rollno_generation_scope)][] = $row;
            }
            foreach ($groups as $key => $rows) {
                if ($affected && ! isset($affected[$key])) {
                    continue;
                }
                $start = $this->start($db, $rows[0]);
                if ($start + count($rows) - 1 > self::MAX_ROLL) {
                    throw ValidationException::withMessages(['roll_no' => 'This roll number sequence has no numbers remaining.']);
                }
                foreach ($this->ordered($db, $rows) as $offset => $row) {
                    if ($row->roll_number_scope !== $key || (int) $row->roll_no !== $start + $offset) {
                        $release[] = $row->id;
                        $changes[$key][$row->id] = $start + $offset;
                    }
                }
            }
            // Release all changing slots before swaps, including scope merges.
            if ($release) {
                $db->table('students')->whereIntegerInRaw('id', $release)->update(['roll_number_scope' => null]);
            }
            foreach ($changes as $key => $numbers) {
                foreach (array_chunk($numbers, 500, true) as $batch) {
                    $case = 'CASE id';
                    foreach ($batch as $id => $number) {
                        $case .= ' WHEN '.(int) $id.' THEN '.(int) $number;
                    }
                    $db->table('students')->whereIntegerInRaw('id', array_keys($batch))
                        ->update(['roll_number_scope' => $key, 'roll_no' => $db->raw($case.' END')]);
                }
            }
        }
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
            $query->addSelect('students.roll_number_scope')->whereNull('students.deleted_at');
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
