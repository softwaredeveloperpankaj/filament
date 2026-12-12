<?php

namespace App\Models;

use App\Services\StudentRollNumberAllocator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class Student extends Model
{
    use SoftDeletes {
        restore as protected restoreSoftDeletedStudent;
    }

    private const ROLL_PLACEMENT = ['branch_id', 'branch_class_id', 'section_id', 'academic_year'];

    protected $fillable = [
        'branch_id',
        'branch_class_id',
        'section_id',
        'form_template_id',
        'registration_number',
        'admission_date',
        'academic_year',
        'form_data',
        'status',
    ];

    protected $casts = [
        'form_data' => 'array',
        'roll_no' => 'integer',
        'admission_date' => 'datetime',
    ];

    // ─── Relationships ───────────────────────────────────────────────

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Class belongs to a Branch — enforced via branch_id scope.
     */
    public function class(): BelongsTo
    {
        return $this->belongsTo(BranchClass::class, 'branch_class_id');
    }

    /**
     * Section belongs to the class — enforced via branch_class_id scope.
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }

    public function formTemplate(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class);
    }

    // ─── Accessors ───────────────────────────────────────────────────

    public function getFormValue(string $key): mixed
    {
        return $this->form_data[$key] ?? null;
    }

    public function getNameAttribute(): string
    {
        $name = trim(($this->form_data['student_name'] ?? $this->form_data['name'] ?? ((($this->form_data['first_name'] ?? '') . ' ' . ($this->form_data['last_name'] ?? '')))) ?? '');
        return $name !== '' ? $name : ($this->registration_number ?? 'Student #' . $this->id);
    }


    public function save(array $options = [])
    {
        $needsAllocation = ! $this->exists || $this->isDirty(self::ROLL_PLACEMENT) || $this->needsRollOnRestore();

        if (! $needsAllocation) {
            return parent::save($options);
        }

        $attributes = $this->getAttributes();
        $original = $this->getRawOriginal();

        try {
            return $this->getConnection()->transaction(function () use ($options, $attributes, $original) {
                if ($this->exists && $this->isDirty(self::ROLL_PLACEMENT)) {
                    $dirty = $this->getDirty();
                    $stored = $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
                    $this->setRawAttributes($stored->getAttributes(), true);
                    $this->setRawAttributes(array_replace($this->getAttributes(), $dirty));
                }

                $saved = parent::save($options);

                if (! $saved) {
                    $this->setRawAttributes($original, true)->setRawAttributes($attributes);
                }

                return $saved;
            });
        } catch (\Throwable $exception) {
            $this->setRawAttributes($original, true)->setRawAttributes($attributes);

            throw $exception;
        }
    }

    public function restore()
    {
        return $this->getConnection()->transaction(function () {
            $dirty = $this->getDirty();
            $stored = $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if (! array_key_exists('roll_number_scope', $stored->getAttributes())) {
                throw ValidationException::withMessages([
                    'roll_no' => 'Run the student roll-number audit and migration before restoring students.',
                ]);
            }

            $this->setRawAttributes($stored->getAttributes(), true);
            $this->setRawAttributes(array_replace($this->getAttributes(), $dirty));

            try {
                return $this->restoreSoftDeletedStudent();
            } catch (\Throwable $exception) {
                $this->setAttribute($this->getDeletedAtColumn(), $stored->getRawOriginal($this->getDeletedAtColumn()));

                throw $exception;
            }
        });
    }

    protected static function booted(): void
    {
        static::creating(function (Student $student) {
            if (empty($student->registration_number)) {
                $student->getConnection()->table('branches')
                    ->where('id', $student->branch_id)->lockForUpdate()->value('id');
                $student->registration_number = static::generateRegistrationNumber($student);
            }

            app(StudentRollNumberAllocator::class)->assign($student);
            $student->admission_date ??= now();
        });

        static::updating(function (Student $student) {
            $student->registration_number = $student->getRawOriginal('registration_number');
            $student->roll_no = $student->getRawOriginal('roll_no');
            if ($student->isDirty('roll_number_scope')) {
                $student->roll_number_scope = $student->getRawOriginal('roll_number_scope');
            }

            if ($student->isDirty(self::ROLL_PLACEMENT) || $student->needsRollOnRestore()) {
                app(StudentRollNumberAllocator::class)->assign($student);
            }
        });
    }

    private function needsRollOnRestore(): bool
    {
        return $this->isDirty($this->getDeletedAtColumn())
            && ! $this->trashed()
            && $this->getRawOriginal('roll_no') === null;
    }

    protected static function generateRegistrationNumber(Student $student): string
    {
        $template = $student->formTemplate ?? FormTemplate::find($student->form_template_id);

        $serial = $template?->registration_serial;

        return $student->getConnection()->transaction(function () use ($student, $serial) {

            $last = static::withTrashed()
                ->where('branch_id', $student->branch_id)
                ->whereNotNull('registration_number')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            // No previous student in this branch yet
            if (!$last) {
                return !empty($serial)
                    ? $serial
                    : static::buildDefaultRegistrationNumber($student, 1);
            }

            // Increment based on the last registration_number's trailing digits
            if (preg_match('/^(.*?)(\d+)$/', $last->registration_number, $matches)) {
                $prefix = $matches[1];
                $number = (int) $matches[2];
                $length = strlen($matches[2]);

                return $prefix . str_pad((string) ($number + 1), $length, '0', STR_PAD_LEFT);
            }

            // Last value didn't match expected pattern — fall back
            return !empty($serial)
                ? $serial
                : static::buildDefaultRegistrationNumber($student, 1);
        });
    }

    protected static function buildDefaultRegistrationNumber(Student $student, int $nextNumber): string
    {
        $branchCode = (string) $student->branch->code;
        $year       = now()->year;
        $paddedNum  = str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);

        return "REG{$branchCode}{$year}{$paddedNum}";
    }    

    public function examEntries(): HasMany
    {
        return $this->hasMany(ExamStudentEntry::class, 'student_id');
    }

    // ─── Optional: Helper scopes ───
    public function scopeForBranch($query, int $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    public function scopeForClassAndSection($query, int $branchClassId, int $sectionId)
    {
        return $query->where('branch_class_id', $branchClassId)
                     ->where('section_id', $sectionId);
    }
}
