<?php

namespace App\Filament\Resources\ClassSections\Schemas;

use App\Models\BranchClass;
use App\Models\ClassSection;
use App\Models\Section;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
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

                                                    if (! $authUser?->hasAnyRole(['admin', 'super_admin'])) {
                                                        return $query->whereKey([]);
                                                    }
                                                    return $query->where('user_id', $authUser->id);
                                                },
                                            )
                                        ->searchable()
                                        ->preload()
                                        ->required(),

                                    Select::make('branch_class_id')
                                        ->label('Class')
                                        ->options(fn(Get $get) => BranchClass::where('branch_id', $get('branch_id'))->pluck('name','id'))
                                        ->live()->required()
                                        ->disabled(fn(Get $get) => !$get('branch_id')),

                                    Select::make('section_id')
                                        ->label('Section')
                                        ->options(function (Get $get) {
                                            if (!$get('branch_id') || !$get('branch_class_id')) {
                                                return [];
                                            }

                                            // Get sections already assigned to this class
                                            $assignedSectionIds = ClassSection::query()
                                                ->where('branch_id', $get('branch_id'))
                                                ->where('branch_class_id', $get('branch_class_id'))
                                                ->pluck('section_id');

                                            // Return only unassigned sections
                                            return Section::where('branch_id', $get('branch_id'))
                                                ->whereNotIn('id', $assignedSectionIds)
                                                ->pluck('name', 'id');
                                        })
                                        ->required()
                                        ->disabled(fn(Get $get) => !$get('branch_class_id')),
                                ]),
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
