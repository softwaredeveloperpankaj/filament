<?php

namespace App\Filament\Resources\Topics\Tables;

use App\Models\ExamSubject;
use App\Models\Topic;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TopicsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([

                TextColumn::make('name')
                    ->label('Topic Name')
                    ->searchable()
                    ->sortable()
                    ->weight('medium')
                    ->tooltip(fn(Topic $record) => $record->description),

                TextColumn::make('examSubject.subject.name')
                    ->label('Exam Subject')
                    ->weight('medium')
                    ->formatStateUsing(function (?string $state, Topic $record): string {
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
                                ->whereColumn('exam_subjects.id', 'topics.exam_subject_id')
                                ->limit(1),
                            $direction
                        );
                    }),

                TextColumn::make('branch.name')
                    ->label('Branch')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('questions_count')
                    ->label('Questions')
                    ->counts('questionBankItems')
                    ->badge()
                    ->color(fn(int $state) => $state > 0 ? 'success' : 'gray'),

                TextColumn::make('order')
                    ->label('Order')
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->trueIcon('heroicon-o-check-circle')
                    ->falseIcon('heroicon-o-x-circle')
                    ->trueColor('success')
                    ->falseColor('danger')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Created At')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label('Updated At')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->label('Deleted At')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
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
            ])
            ->recordActionsColumnLabel('Actions')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ])
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
