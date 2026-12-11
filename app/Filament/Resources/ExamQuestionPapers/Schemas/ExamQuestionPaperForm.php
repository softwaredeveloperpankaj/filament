<?php

namespace App\Filament\Resources\ExamQuestionPapers\Schemas;

use App\Models\ExamSubject;
use App\Models\QuestionBank;
use App\Models\QuestionBankItem;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Textarea;

use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Unique;

class ExamQuestionPaperForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Exam Question Paper Information')
                ->icon('heroicon-o-document-text')
                ->schema([
                    Section::make('Paper Configuration')
                        ->icon('heroicon-o-cog-6-tooth')
                        ->description('Link this paper to an exam subject and select a question bank to draw questions from.')
                        ->schema([
                            Grid::make([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])->schema([

                                // Exam (scoped to user's branch)
                                Select::make('exam_id')
                                    ->label('Exam')
                                    ->relationship('exam', 'name')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set) => $set('exam_subject_id', null))
                                    ->disabled(fn ($record) => $record !== null),

                                // Exam Subject with unique validation scoped to exam_id
                                Select::make('exam_subject_id')
                                    ->label('Exam Subject')
                                    ->options(fn (Get $get) => $get('exam_id')
                                        ? ExamSubject::query()
                                            ->where('exam_id', $get('exam_id'))
                                            ->with(['subject', 'branchClass'])
                                            ->get()
                                            ->mapWithKeys(fn (ExamSubject $examSubject) => [
                                                $examSubject->id => trim(
                                                    ($examSubject->branchClass?->name ? $examSubject->branchClass->name . ' - ' : '')
                                                    . ($examSubject->subject?->name ?? 'Unknown Subject')
                                                ),
                                            ])
                                            ->all()
                                        : [])
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->disabled(fn ($record) => $record !== null)
                                    ->afterStateUpdated(fn (Set $set) => $set('question_bank_id', null))
                                    ->unique(
                                        table: 'exam_question_papers',
                                        column: 'exam_subject_id',
                                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('exam_id', $get('exam_id')),
                                        ignoreRecord: true
                                    )
                                    ->validationMessages([
                                        'unique' => 'A question paper already exists for this exam and subject combination.',
                                    ]),

                                // Question Bank (scoped to exam subject's subject + branch)
                                Select::make('question_bank_id')
                                    ->label('Question Bank')
                                    ->options(function (Get $get) {
                                        $examSubject = ExamSubject::find($get('exam_subject_id'));
                                        if (! $examSubject) {
                                            return [];
                                        }
                                        return QuestionBank::query()
                                            ->where('branch_id', $examSubject->exam->branch_id)
                                            ->where('exam_subject_id', $examSubject->id)
                                            ->where('is_active', true)
                                            ->pluck('name', 'id');
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->helperText('Only active banks matching this subject and branch are shown.'),

                                // Shuffle Questions
                                Toggle::make('is_shuffled')
                                    ->label('Shuffle Questions')
                                    ->default(false)
                                    ->helperText('Randomize question order for each student attempt.'),
                            ]),
                        ])
                        ->collapsible(),

                    Section::make('Select Questions')
                        ->icon('heroicon-o-list-bullet')
                        ->description('Pick questions from the bank and assign marks per question.')
                        ->schema([
                            Select::make('selected_question_ids')
                                ->label('Questions')
                                ->multiple()
                                ->options(fn (Get $get) => $get('question_bank_id')
                                    ? QuestionBankItem::query()
                                        ->where('question_bank_id', $get('question_bank_id'))
                                        ->where('is_active', true)
                                        ->get()
                                        ->mapWithKeys(fn ($q) => [$q->id => str($q->question_text)->limit(80) . " ({$q->marks} marks)"])
                                    : [])
                                ->searchable()
                                ->preload()
                                ->required()
                                ->live()
                                ->helperText('Select at least 5 questions to generate a valid paper.')
                                ->dehydrated(false)
                                ->formatStateUsing(function ($record) {
                                    if (! $record || empty($record->selected_questions)) {
                                        return [];
                                    }

                                    return array_keys($record->selected_questions);
                                })
                                ->afterStateUpdated(function ($state, Set $set) {
                                    if (is_array($state)) {
                                        $marksMap = QuestionBankItem::whereIn('id', $state)
                                            ->pluck('marks', 'id')
                                            ->toArray();
                                
                                        $set('selected_questions', $marksMap);
                                    }
                                }),

                            KeyValue::make('selected_questions')
                                ->label('Assigned Marks per Question')
                                ->keyLabel('Question ID')
                                ->valueLabel('Marks')
                                ->addable(false)
                                ->deletable(false)
                                ->editableKeys(false)
                                ->helperText('Auto-populated from selection above. Adjust marks per question if needed.'),
                        ])
                        ->collapsible(),

                    Section::make('Paper Sections & Instructions')
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            KeyValue::make('sections')
                                ->label('Paper Sections')
                                ->keyLabel('Section (A, B, C...)')
                                ->valueLabel('Description / Marks')
                                ->addActionLabel('Add Section')
                                ->default([
                                    'A' => 'MCQ - 20 Marks',
                                    'B' => 'Short Answer - 30 Marks',
                                    'C' => 'Long Answer - 50 Marks',
                                ]),

                            Textarea::make('instructions')
                                ->label('Paper Instructions')
                                ->rows(3)
                                ->placeholder('General instructions printed at the top of the paper...'),

                            Hidden::make('generated_by')
                                ->default(fn () => Auth::id()),

                            Hidden::make('total_marks')
                                ->default(0),
                        ])
                        ->collapsible(),
                ])
                ->columnSpanFull()
                ->collapsible(),
        ]);
    }
}
