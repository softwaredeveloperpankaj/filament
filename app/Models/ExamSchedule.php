<?php

namespace App\Models;

use App\Models\Concerns\HasBranchScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ExamSchedule extends Model
{
    use HasFactory, HasBranchScope;

    protected $fillable = [
        'exam_id',
        'branch_class_id',
        'section_id',
        'exam_subject_id',
        'exam_date',
        'start_time',
        'end_time',
        'room_number',
        'invigilator_id',
        'instructions',
    ];

    protected $casts = [
        'exam_date'  => 'date',
        'start_time' => 'datetime:H:i',
        'end_time'   => 'datetime:H:i',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function examSubject(): BelongsTo
    {
        return $this->belongsTo(ExamSubject::class);
    }

    public function invigilator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invigilator_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }

    protected static function booted(): void
    {
        static::saving(function (ExamSchedule $schedule) {
            if (! $schedule->isDirty(['exam_id', 'exam_subject_id', 'branch_class_id', 'section_id',
                'exam_date', 'start_time', 'end_time', 'room_number', 'invigilator_id'])) {
                return;
            }

            if ($schedule->isDirty('exam_id')) {
                $schedule->unsetRelation('exam');
            }
            if ($schedule->isDirty('exam_subject_id')) {
                $schedule->unsetRelation('examSubject');
            }

            if (! $schedule->exists && ! $schedule->end_time && $schedule->start_time && $schedule->examSubject) {
                $schedule->end_time = $schedule->start_time->copy()->addMinutes($schedule->examSubject->duration_minutes);
            }

            $schedule->validateSchedule();
        });
    }

    public function getDurationAttribute(): int
    {
        if (!$this->start_time || !$this->end_time) {
            return 0;
        }

        return $this->start_time->diffInMinutes($this->end_time);
    }

    public function validateSchedule(): void
    {
        $exam = $this->exam;
        if (! $exam) {
            throw ValidationException::withMessages(['exam_id' => 'Select a valid exam.']);
        }

        if (! $this->start_time || ! $this->end_time || $this->start_time->format('H:i') >= $this->end_time->format('H:i')) {
            throw ValidationException::withMessages([
                'start_time' => 'Start time must be before end time.',
                'end_time' => 'End time must be after the start time.',
            ]);
        }

        if (! $this->exam_date || ! $this->exam_date->betweenIncluded($exam->start_date, $exam->end_date)) {
            throw ValidationException::withMessages([
                'exam_date' => 'Exam date must be within the exam date range.',
            ]);
        }

        if ($errors = $this->scheduleConflicts()) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array<string, string> */
    public function scheduleConflicts(): array
    {
        $exam = $this->exam;
        $subject = $this->examSubject;

        if (! $exam || ! $subject || (int) $subject->exam_id !== (int) $this->exam_id) {
            return ['exam_subject_id' => 'Select a subject belonging to this exam.'];
        }

        $class = $this->branch_class_id ?? $subject->branch_class_id;
        $section = $this->section_id ?? $subject->section_id;
        if (($subject->branch_class_id && (int) $subject->branch_class_id !== (int) $class)
            || ($subject->section_id && (int) $subject->section_id !== (int) $section)) {
            return ['exam_subject_id' => 'Select a subject for this class and section.'];
        }

        $others = static::query()->when($this->getKey(), fn ($query, $id) => $query->whereKeyNot($id));
        $duplicate = (clone $others)->where('exam_id', $this->exam_id)
            ->where(function ($query) use ($subject, $class, $section) {
                $query->where('exam_subject_id', $subject->id)
                    ->orWhere(fn ($query) => $query->where('branch_class_id', $class)
                        ->where('section_id', $section)
                        ->whereHas('examSubject', fn ($query) => $query->where('subject_id', $subject->subject_id)));
            })->exists();

        if ($duplicate) {
            return ['exam_subject_id' => 'This subject is already scheduled for this exam, class and section.'];
        }

        $schedules = $others->whereDate('exam_date', $this->exam_date)
            ->whereHas('exam', fn ($query) => $query->where('branch_id', $exam->branch_id))
            ->with('examSubject')
            ->get();

        $errors = [];
        $start = $this->start_time->format('H:i');
        $end = $this->end_time->format('H:i');

        foreach ($schedules as $other) {
            $otherStart = $other->start_time->format('H:i');
            $otherEnd = $other->end_time->format('H:i');
            if ($start >= $otherEnd || $end <= $otherStart) {
                continue;
            }

            $sameGroup = $class && $section
                && (int) $class === (int) ($other->branch_class_id ?? $other->examSubject?->branch_class_id)
                && (int) $section === (int) ($other->section_id ?? $other->examSubject?->section_id);

            if ($sameGroup) {
                $errors['exam_subject_id'] = 'This class and section already has another exam during this time.';
                continue;
            }

            $sameRoom = filled($this->room_number) && (string) $this->room_number === (string) $other->room_number;
            if ($sameRoom && (int) $this->exam_id === (int) $other->exam_id
                && $start === $otherStart && $end === $otherEnd
                && (int) $subject->subject_id === (int) $other->examSubject?->subject_id) {
                continue;
            }

            if ($sameRoom) {
                $errors['room_number'] = 'This room is already assigned to another exam during this time.';
            }
            if ($this->invigilator_id && (int) $this->invigilator_id === (int) $other->invigilator_id) {
                $errors['invigilator_id'] = 'This invigilator is already assigned to another exam during this time.';
            }
        }

        return $errors;
    }
}
