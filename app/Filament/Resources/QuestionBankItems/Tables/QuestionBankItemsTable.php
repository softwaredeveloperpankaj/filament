<?php

namespace App\Filament\Resources\QuestionBankItems\Tables;

use App\Enums\DifficultyLevel;
use App\Enums\QuestionType;
use App\Models\ExamSubject;
use App\Models\QuestionBankItem;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class QuestionBankItemsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('question_text')
                    ->label('Question')
                    ->limit(60)
                    ->tooltip(fn (QuestionBankItem $record) => $record->question_text)
                    ->weight('medium')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('questionBank.name')
                    ->label('Question Bank')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('examSubject.subject.name')
                    ->label('Subject')
                    ->weight('medium')
                    ->formatStateUsing(function (?string $state, QuestionBankItem $record): string {
                        $subject = $record->examSubject?->subject;
                        $name = $subject?->name ?? $state;
                        $code = $subject?->code;

                        if (! $name) {
                            return '—';
                        }

                        return $code ? "{$name} ({$code})" : $name;
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('examSubject.subject', function (Builder $subQuery) use ($search): void {
                            $subQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        });
                    })
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderBy(
                            DB::table('subjects')
                                ->select('subjects.name')
                                ->join('exam_subjects', 'exam_subjects.subject_id', '=', 'subjects.id')
                                ->whereColumn('exam_subjects.id', 'question_banks.exam_subject_id')
                                ->limit(1),
                            $direction
                        );
                    }),
                TextColumn::make('topic.name')
                    ->label('Topic')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('question_type')
                    ->label('Type')
                    ->badge()
                    ->sortable()
                    ->icon(fn (QuestionType $state): string => match ($state) {                       
                        QuestionType::MCQ->value => 'heroicon-o-list-bullet',
                        QuestionType::TRUE_FALSE->value => 'heroicon-o-check-badge',
                        QuestionType::FILL_BLANK->value => 'heroicon-o-pencil-square',
                        QuestionType::MATCHING->value => 'heroicon-o-arrows-right-left',
                        QuestionType::SHORT_ANSWER->value => 'heroicon-o-chat-bubble-left-right',
                        QuestionType::LONG_ANSWER->value => 'heroicon-o-document-text',
                        default => 'heroicon-o-question-mark-circle',
                    }),
                TextColumn::make('difficulty')
                    ->label('Difficulty')
                    ->badge()
                    ->sortable(),
                TextColumn::make('marks')
                    ->label('Marks')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('negative_marks')
                    ->label('Negative')
                    ->badge()
                    ->color('warning')
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->sortable(),
                TextColumn::make('created_by')
                    ->label('Created By')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault:true),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('question_bank_id')
                    ->label('Question Bank')
                    ->relationship('questionBank', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('exam_subject_id')
                    ->label('Exam Subject')
                    ->options(function (): array {
                        return ExamSubject::query()
                            ->with('subject')
                            ->get()
                            ->mapWithKeys(function (ExamSubject $examSubject): array {
                                $name = $examSubject->subject?->name;
                                $code = $examSubject->subject?->code;

                                $label = $name
                                    ? ($code ? "{$name} ({$code})" : $name)
                                    : "Exam Subject #{$examSubject->id}";

                                return [$examSubject->id => $label];
                            })
                            ->sort()
                            ->all();
                    })
                    ->searchable(),

                SelectFilter::make('question_type')
                    ->label('Type')
                    ->options(QuestionType::class),

                SelectFilter::make('difficulty')
                    ->label('Difficulty')
                    ->options(DifficultyLevel::class),

                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->trueLabel('Active')
                    ->falseLabel('Inactive'),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make()
                        ->icon('heroicon-o-eye')
                        ->color('info'),
                    EditAction::make()
                        ->icon('heroicon-o-pencil')
                        ->color('primary'),
                    Action::make('duplicate')
                        ->label('Duplicate')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (QuestionBankItem $record): void {
                            $new = $record->replicate();
                            $new->question_text = '[Copy] ' . $record->question_text;
                            $new->save();
                            Notification::make()
                                ->title('Question duplicated successfully')
                                ->success()
                                ->send();
                        }),
                    DeleteAction::make()
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation(),
                ]),
            ])
            ->recordActionsColumnLabel('Actions')
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activate')
                        ->label('Activate')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(fn ($records) => $records->each->update(['is_active' => true])),
                    BulkAction::make('deactivate')
                        ->label('Deactivate')
                        ->icon('heroicon-o-x-circle')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(fn ($records) => $records->each->update(['is_active' => false])),
                    DeleteBulkAction::make()
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation(),
                ]),
            ])
            ->emptyStateHeading('No questions found')
            ->emptyStateDescription('Create your first question to start building question banks.')
            ->emptyStateIcon('heroicon-o-question-mark-circle')
            ->paginated([25, 50, 100]);
    }
}
