<?php

namespace App\Filament\Resources\ClassSections\Schemas;

use App\Models\BranchClass;
use App\Models\ClassSection;
use App\Models\Section;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class ClassSectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SchemaSection::make('Class Section Information')
                    ->icon('heroicon-o-rectangle-group')
                    ->schema([
                        SchemaSection::make('Class & Section Assignment')
                            ->description('Select the branch, class, and an available section.')
                            ->icon('heroicon-o-squares-2x2')
                            ->schema([
                                Grid::make([
                                    'default' => 1,
                                    'sm' => 2,
                                    'lg' => 3,
                                ])->schema([
                                    Select::make('branch_id')
                                        ->relationship(
                                            name: 'branch',
                                            titleAttribute: 'name',
                                            modifyQueryUsing: function (Builder $query): Builder {
                                                $authUser = Auth::user();

                                                if ($authUser?->hasRole('super_admin')) {
                                                    return $query;
                                                }

                                                if ($authUser?->hasRole('admin')) {
                                                    // Replace 'user_id' with your actual Branch-to-User column
                                                    return $query->where('user_id', $authUser->id);
                                                }

                                                return $query->whereKey([]);
                                            },
                                        )
                                        ->searchable()
                                        ->preload()
                                        ->live()
                                        ->afterStateUpdated(function (Set $set): void {
                                            $set('branch_class_id', null);
                                            $set('section_id', null);
                                        })
                                        ->required(),

                                    Select::make('branch_class_id')
                                        ->label('Class')
                                        ->options(fn (Get $get) => BranchClass::query()
                                            ->where('branch_id', $get('branch_id'))
                                            ->pluck('name', 'id'))
                                        ->searchable()
                                        ->live()
                                        ->afterStateUpdated(fn (Set $set) => $set('section_id', null))
                                        ->required()
                                        ->disabled(fn (Get $get): bool => blank($get('branch_id'))),

                                    Select::make('section_id')
                                        ->label('Section')
                                        ->options(function (Get $get, ?ClassSection $record) {
                                            if (blank($get('branch_id')) || blank($get('branch_class_id'))) {
                                                return [];
                                            }

                                            $assignedSectionIds = ClassSection::query()
                                                ->where('branch_id', $get('branch_id'))
                                                ->where('branch_class_id', $get('branch_class_id'))
                                                ->when($record, fn (Builder $q) => $q->whereKeyNot($record->id))
                                                ->pluck('section_id');

                                            return Section::query()
                                                ->where('branch_id', $get('branch_id'))
                                                ->whereNotIn('id', $assignedSectionIds)
                                                ->pluck('name', 'id');
                                        })
                                        ->searchable()
                                        ->required()
                                        ->disabled(fn (Get $get): bool => blank($get('branch_class_id'))),
                                ]),
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
