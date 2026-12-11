<?php

namespace App\Filament\Resources\QuestionBanks\Schemas;

use App\Models\ExamSubject;
use App\Models\Subject;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class QuestionBankForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Question Bank Setup')
                ->icon('heroicon-o-folder')
                ->schema([
                    Section::make('Bank Assignment')
                        ->description('Select the branch and subject that this question bank belongs to.')
                        ->icon('heroicon-o-rectangle-stack')
                        ->schema([
                            Grid::make([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])->schema([
                                Select::make('branch_id')->label('Branch')->relationship('branch', 'name')->searchable()->preload()->required()->live()
                                    ->afterStateUpdated(fn($state, callable $set) => $set('subject_id', null)),

                                Select::make('exam_subject_id')
                                        ->label('Exam Subject')
                                        ->relationship(
                                            name: 'examSubject',
                                            titleAttribute: 'id',
                                            modifyQueryUsing: function (Builder $query, Get $get): Builder {
                                                $query->with(['subject', 'branchClass', 'section']);

                                                $branchId = $get('branch_id');
                                                if ($branchId) {
                                                    $query->whereHas('subject', fn (Builder $q) => $q->where('branch_id', $branchId));
                                                }

                                                return $query;
                                            }
                                        )
                                        ->getOptionLabelFromRecordUsing(function (ExamSubject $record): string {
                                            return $record->subject
                                                ? "{$record->subject->name} ({$record->subject->code})"
                                                : "Exam Subject #{$record->id}";
                                        })
                                        ->searchable()
                                        ->preload()
                                        ->required(),


                            ]),
                        ])
                        ->collapsible(),

                    Section::make('Bank Information')
                        ->description('Configure the bank name, URL slug, question mix, and usage status.')
                        ->icon('heroicon-o-clipboard-document-list')
                        ->schema([
                            Grid::make([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])->schema([
                                TextInput::make('name')->label('Bank Name')->placeholder('e.g. Mathematics - Chapter 1-5, Physics Term 1')->required()->maxLength(150)->live(onBlur: true)
                                    ->afterStateUpdated(fn($state, callable $set) => $set('slug', Str::slug($state))),
                                TextInput::make('slug')->label('Slug')->required()->maxLength(160)->unique(ignoreRecord: true)->helperText('Auto-generated from name. Used in URLs.'),
                                Select::make('type')->label('Question Type Mix')->options([
                                    'objective' => 'Objective Only (MCQ, True/False, Fill Blank)',
                                    'subjective' => 'Subjective Only (Short/Long Answer)',
                                    'mixed' => 'Mixed (Both Objective & Subjective)',
                                ])->required()->default('mixed')->helperText('Determines which question types are allowed in this bank.'),
                                Textarea::make('description')->label('Description')->rows(3)->columnSpanFull()->placeholder('What topics/chapters does this bank cover? Any special instructions for teachers?'),
                                Toggle::make('is_active')->label('Active')->default(true)->helperText('Inactive banks cannot be used to generate exam papers.'),
                                Hidden::make('created_by')->default(Auth::id()),
                            ]),
                        ])
                        ->collapsible(),
                ])
                ->columnSpanFull()
                ->collapsible(),
        ]);
    }
}
