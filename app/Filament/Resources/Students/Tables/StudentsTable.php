<?php

namespace App\Filament\Resources\Students\Tables;

use App\Filament\Exports\StudentExporter;
use App\Models\Student;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordClasses(fn (Student $record): ?string => $record->trashed() ? 'student-row-trashed' : null)
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                    
                ImageColumn::make('form_data.student_photo')
                    ->label('Student Photo')
                    ->toggleable()
                    ->circular()
                    ->imageSize(40),

                TextColumn::make('branch.name')
                    ->label('Branch')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('registration_number')
                    ->label('Reg. No.')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->toggleable(),

                TextColumn::make('roll_no')
                    ->label('Roll No.')
                    ->placeholder('—')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('students.roll_no IS NULL')
                        ->orderBy($query->getConnection()->raw('CAST(students.roll_no AS SIGNED)'), $direction))
                    ->toggleable(),

                TextColumn::make('form_data.student_name')   // ← adjust to your field_key
                    ->label('Student Name')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),


                TextColumn::make('class.name')
                    ->label('Class')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('section.name')
                    ->label('Section')
                    ->toggleable(),

                TextColumn::make('academic_year')
                    ->sortable()
                    ->toggleable(),

                SelectColumn::make('status')
                    ->options([
                        'pending'   => 'Pending',
                        'confirmed' => 'Confirmed',
                        'rejected'  => 'Rejected',
                    ])
                    ->default('pending')
                    ->selectablePlaceholder(false)
                    ->visible(fn () => auth()->user()->can('ApproveStudent:Student'))
                    ->toggleable(),


                TextColumn::make('admission_date')
                    ->date()
                    ->placeholder('Pending')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make()
                        ->requiresConfirmation()
                        ->modalHeading(fn (Student $record): string => "Delete {$record->name} (Roll #{$record->roll_no})?")
                        ->modalDescription('Remaining students will be renumbered alphabetically.')
                        ->modalSubmitActionLabel('Delete student'),
                    RestoreAction::make()
                        ->modalDescription('The student will rejoin the alphabetical sequence.'),
                    ForceDeleteAction::make()
                        ->modalDescription('Permanently deleting this student also deletes their exam entries and dependent exam records.'),
                ]),
            ])
            ->recordActionsColumnLabel('Actions')
            ->toolbarActions([
                BulkActionGroup::make([
                    ExportBulkAction::make()
                        ->exporter(StudentExporter::class)
                        ->before(function (Collection $records, ExportBulkAction $action) {
                            $students = Student::query()
                                ->whereIn('id', $records->all())
                                ->get();

                            if ($students->pluck('branch_id')->unique()->count() > 1) {
                                Notification::make()
                                    ->title('Export failed')
                                    ->body('All selected students must belong to the same branch to export.')
                                    ->danger()
                                    ->send();
                                $action->cancel();
                            }
                        }),

                    RestoreBulkAction::make(),
                    DeleteBulkAction::make()
                        ->requiresConfirmation()
                        ->modalHeading('Delete selected students?')
                        ->modalDescription('Remaining students will be renumbered alphabetically.')
                        ->modalSubmitActionLabel('Yes, delete selected'),
                ]),
            ]);
    }
}
