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
        return StudentRollNumberAllocator::name($this->form_data ?? []) ?: ($this->registration_number ?? 'Student #'.$this->id);
    }

    public function save(array $options = [])
    {
        if ($this->exists && ! $this->isDirty([...self::ROLL_PLACEMENT, 'form_template_id', 'form_data', 'deleted_at', 'roll_no', 'roll_number_scope'])) {
            return parent::save($options);
        }

        return $this->withAllocation(fn () => parent::save($options));
    }

    public function delete()
    {
        return $this->exists ? $this->withAllocation(fn () => parent::delete()) : null;
    }

    private function withAllocation(callable $write)
    {
        $allocator = app(StudentRollNumberAllocator::class);
        $db = $this->getConnection();
        $snapshot = clone $this;
        try {
            return $db->transaction(function () use ($allocator, $db, $write) {
                $allocator->lock($db, [$this->getRawOriginal('branch_id'), $this->branch_id]);
                $placements = [];
                if ($this->exists) {
                    $dirty = $this->getDirty();
                    $stored = $this->newQueryWithoutScopes()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
                    $placements[] = $stored;
                    $this->setRawAttributes($stored->getAttributes(), true);
                    $this->setRawAttributes(array_replace($stored->getAttributes(), $dirty));
                } else {
                    $this->roll_no = $this->roll_number_scope = null;
                }

                $result = $write();
                if ($result) {
                    $placements[] = $this;
                    $allocator->rebuild($db, $placements);
                    if ($this->exists) {
                        $roll = $db->table('students')->where('id', $this->id)->first(['roll_no', 'roll_number_scope']);
                        $this->forceFill((array) $roll)->syncOriginalAttributes(['roll_no', 'roll_number_scope']);
                    }
                }

                return $result;
            });
        } catch (\Throwable $exception) {
            $this->exists = $snapshot->exists;
            $this->wasRecentlyCreated = $snapshot->wasRecentlyCreated;
            $this->setRawAttributes($snapshot->getRawOriginal(), true)->setRawAttributes($snapshot->getAttributes());
            throw $exception;
        }
    }

    public function restore()
    {
        return $this->getConnection()->transaction(function () {
            app(StudentRollNumberAllocator::class)->lock($this->getConnection(), [$this->getRawOriginal('branch_id'), $this->branch_id]);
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

            $student->admission_date ??= now();
        });

        static::updating(function (Student $student) {
            $student->registration_number = $student->getRawOriginal('registration_number');
            $student->roll_no = $student->getRawOriginal('roll_no');
            if ($student->isDirty(self::ROLL_PLACEMENT)) {
                $student->roll_number_scope = null;
            } elseif ($student->isDirty('roll_number_scope')) {
                $student->roll_number_scope = $student->getRawOriginal('roll_number_scope');
            }

        });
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
