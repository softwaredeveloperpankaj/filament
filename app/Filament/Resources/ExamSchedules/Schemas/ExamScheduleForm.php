<?php

namespace App\Filament\Resources\ExamSchedules\Schemas;

use App\Enums\RoomNumber;
use App\Filament\Resources\ExamSchedules\ExamScheduleResource;
use App\Models\BranchClass;
use App\Models\ClassSection;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSubject;
use App\Models\User;
use Carbon\Carbon;
use Closure;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ExamScheduleForm
{
    public static function examOptionsQuery(?int $branchId = null)
    {
        return Exam::query()->when(
            $branchId !== null,
            fn ($query) => $query->where('branch_id', $branchId)
        );
    }

    public static function invigilatorOptionsQuery(?int $examId = null, ?int $fallbackBranchId = null)
    {
        $branchId = $examId ? (Exam::find($examId)?->branch_id ?? $fallbackBranchId) : $fallbackBranchId;

        return User::query()->when(
            $branchId !== null,
            fn ($query) => $query->where('branch_id', $branchId)
        );
    }

    protected static function timeToMinutes(mixed $time): ?int
    {
        if (blank($time)) {
            return null;
        }

        $parsed = Carbon::parse($time);

        return ((int) $parsed->format('H') * 60) + (int) $parsed->format('i');
    }

    protected static function conflictRule(string $field): Closure
    {
        return function (Get $get, ?ExamSchedule $record) use ($field): array {
            return [
                function (string $attribute, $value, Closure $fail) use ($get, $record, $field): void {
                    $data = [];
                    foreach (['exam_id', 'branch_class_id', 'section_id', 'exam_subject_id',
                        'exam_date', 'start_time', 'end_time', 'room_number', 'invigilator_id'] as $key) {
                        $data[$key] = $get($key);
                        if ($key !== 'invigilator_id' && blank($data[$key])) {
                            return;
                        }
                    }

                    $id = $record?->getKey();
                    $errors = once(function () use ($data, $id) {
                        $schedule = new ExamSchedule($data);
                        $schedule->id = $id;

                        return $schedule->scheduleConflicts();
                    });

                    if (isset($errors[$field])) {
                        $fail($errors[$field]);
                    }
                },
            ];
        };
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 3])->components([
            Section::make('Exam Schedule Information')
                ->icon('heroicon-o-calendar-days')
                ->schema([
                    Section::make('Exam Reference')
                        ->icon('heroicon-o-academic-cap')
                        ->columns([
                            'default' => 1,
                            'sm' => 2,
                            'lg' => 2,
                        ])
                        ->schema([
                            Select::make('exam_id')
                                ->label('Exam')
                                ->options(fn () => self::examOptionsQuery(Auth::user()?->branch_id)
                                    ->get()
                                    ->mapWithKeys(fn ($exam) => [
                                        $exam->id => "{$exam->name}",
                                    ]))
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (Set $set, Get $get) {
                                    $exam = Exam::find($get('exam_id'));

                                    $set('branch_class_id', $exam?->branch_class_id);
                                    $set('section_id', $exam?->section_id);
                                    $set('exam_subject_id', null);
                                }),

                            Select::make('branch_class_id')
                                ->label('Class')
                                ->options(function (Get $get) {
                                    $exam = Exam::find($get('exam_id'));
                                    return BranchClass::query()
                                        ->where('branch_id', $exam?->branch_id)
                                        ->pluck('name', 'id')
                                        ->all();
                                })
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (Set $set) {
                                    $set('section_id', null);
                                    $set('exam_subject_id', null);
                                }),

                            Select::make('section_id')
                                ->label('Section')
                                ->options(fn (Get $get) => $get('branch_class_id')
                                    ? ClassSection::query()
                                        ->where('branch_class_id', $get('branch_class_id'))
                                        ->with('section')
                                        ->get()
                                        ->pluck('section.name', 'section_id')
                                    : [])
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Set $set) => $set('exam_subject_id', null)),

                            Select::make('exam_subject_id')
                                ->label('Subject')
                                ->options(function (Get $get) {
                                    $examId = $get('exam_id');
                                    $branchClassId = $get('branch_class_id');
                                    $sectionId = $get('section_id');

                                    if (! $examId || ! $branchClassId || ! $sectionId) {
                                        return [];
                                    }

                                    return ExamSubject::query()
                                        ->where('exam_id', $examId)
                                        ->where('branch_class_id', $branchClassId)
                                        ->where('section_id', $sectionId)
                                        ->with('subject')
                                        ->get()
                                        ->mapWithKeys(fn ($examSubject) => [
                                            $examSubject->id => $examSubject->subject
                                                ? $examSubject->subject->name . ' (' . $examSubject->subject->code . ')'
                                                : 'Unknown Subject',
                                        ])
                                        ->all();
                                })
                                ->rules(self::conflictRule('exam_subject_id'))
                                ->disableOptionWhen(function (Get $get, ?ExamSchedule $record, $value): bool {
                                    $examId = $get('exam_id');
                                    $classId = $get('branch_class_id');
                                    $sectionId = $get('section_id');
                                    $ignoreId = $record?->getKey();

                                    // Load the scheduled options once for the whole dropdown.
                                    $scheduled = once(function () use ($examId, $classId, $sectionId, $ignoreId) {
                                        $options = ExamSubject::query()
                                            ->where('exam_id', $examId)
                                            ->where('branch_class_id', $classId)
                                            ->where('section_id', $sectionId);

                                        $subjectIds = (clone $options)
                                            ->whereHas('schedules', fn ($query) => $query
                                                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId)))
                                            ->select('subject_id');

                                        return $options->whereIn('subject_id', $subjectIds)
                                            ->pluck('id')
                                            ->flip();
                                    });

                                    return $scheduled->has($value);
                                })
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (Get $get, Set $set) {
                                    $examSubject = ExamSubject::with('exam')->find($get('exam_subject_id'));

                                    if (! $examSubject) {
                                        return;
                                    }

                                    $exam = $examSubject->exam;
                                    $set('exam_date', $exam?->start_date?->toDateString());
                                    $set('start_time', $exam?->start_time?->format('H:i'));

                                    if ($examSubject->duration_minutes && $exam?->start_time) {
                                        $set(
                                            'end_time',
                                            $exam->start_time->copy()->addMinutes((int) $examSubject->duration_minutes)->format('H:i')
                                        );
                                    }
                                }),
                        ])
                        ->collapsible(),

                    Section::make('Schedule Details')
                        ->icon('heroicon-o-calendar-days')
                        ->columns([
                            'default' => 1,
                            'sm' => 2,
                            'lg' => 2,
                        ])
                        ->schema([
                            DatePicker::make('exam_date')
                                ->label('Exam Date')
                                ->required()
                                ->native(false)
                                ->displayFormat('d M Y')
                                ->minDate(fn (Get $get) => Exam::find($get('exam_id'))?->start_date)
                                ->maxDate(fn (Get $get) => Exam::find($get('exam_id'))?->end_date),

                            Select::make('room_number')
                                ->label('Room Number')
                                ->options(RoomNumber::forFilamentSelect())
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->helperText('Independent exams cannot overlap in the same room.')
                                ->rules(self::conflictRule('room_number')),

                            TimePicker::make('start_time')
                                ->label('Start Time')
                                ->required()
                                ->seconds(false)
                                ->live()
                                ->rules(fn (Get $get): array => [
                                    function (string $attribute, $value, Closure $fail) use ($get): void {
                                        if (
                                            filled($value) &&
                                            filled($get('end_time')) &&
                                            self::timeToMinutes($value) >= self::timeToMinutes($get('end_time'))
                                        ) {
                                            $fail('Start time must be earlier than end time.');
                                        }
                                    },
                                ]),

                            TimePicker::make('end_time')
                                ->label('End Time')
                                ->required()
                                ->seconds(false)
                                ->live()
                                ->after('start_time')
                                ->rules(fn (Get $get): array => [
                                    function (string $attribute, $value, Closure $fail) use ($get): void {
                                        if (
                                            filled($value) &&
                                            filled($get('start_time')) &&
                                            self::timeToMinutes($value) <= self::timeToMinutes($get('start_time'))
                                        ) {
                                            $fail('End time must be later than start time.');
                                        }
                                    },
                                ]),

                            Select::make('invigilator_id')
                                ->label('Invigilator')
                                ->options(fn (Get $get) => self::invigilatorOptionsQuery(
                                    $get('exam_id'),
                                    Auth::user()?->branch_id
                                )
                                    ->whereHas('roles', fn ($q) => $q->whereIn('name', ['teacher', 'principal']))
                                    ->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->live()
                                ->placeholder('Select invigilator')
                                ->rules(self::conflictRule('invigilator_id')),

                            Textarea::make('instructions')
                                ->label('Subject-Specific Instructions')
                                ->rows(3)
                                ->placeholder('Additional instructions for this subject...'),
                        ])
                        ->collapsible(),
                ])
                ->columnSpan(['default' => 1, 'lg' => 2])
                ->collapsible(),

            Section::make('Saved Schedules')
                ->icon('heroicon-o-clock')
                ->description('Latest 20 schedules, newest first.')
                ->visible(fn (): bool => ExamScheduleResource::canViewAny())
                ->schema([
                    View::make('filament.exam-schedules.saved-schedules')
                        ->viewData(fn (): array => [
                            'schedules' => ExamScheduleResource::getEloquentQuery()
                                ->whereIn('exam_id', self::examOptionsQuery(Auth::user()?->branch_id)->select('id'))
                                ->with(['examSubject.branchClass', 'examSubject.section'])
                                ->latest()
                                ->orderByDesc('id')
                                ->limit(20)
                                ->get(),
                        ]),
                ])
                ->collapsible(),
        ]);
    }
}
