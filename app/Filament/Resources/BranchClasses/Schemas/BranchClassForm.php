<?php

namespace App\Filament\Resources\BranchClasses\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class BranchClassForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Branch Class Information')
                    ->icon('heroicon-o-building-office-2')
                    ->schema([
                        Section::make('Class Details')
                            ->description('Configure the branch and starting roll number for this class.')
                            ->icon('heroicon-o-academic-cap')
                            ->schema([
                                Grid::make([
                                    'default' => 1,
                                    'sm' => 2,
                                    'lg' => 3,
                                ])->schema([
                                    Select::make('branch_id')
                                        ->label('Select Branch')
                                        // ->relationship('branch', 'name')
                                        ->relationship(
                                                name: 'branch',
                                                titleAttribute: 'name',
                                                modifyQueryUsing: function (Builder $query): Builder {
                                                    $authUser = Auth::user();
                                                    if ($authUser?->hasRole('super_admin')) {
                                                        return $query;
                                                    }

                                                    if ($authUser?->hasRole('admin')) {
                                                        return $query->where('id', $authUser->id);
                                                    }

                                                    // Fallback if neither super_admin nor admin
                                                    return $query->whereKey([]);
                                                },
                                            )
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->placeholder('Select a branch'),
                                    TextInput::make('name')
                                        ->required()
                                        ->placeholder('Class name'),
                                    TextInput::make('starting_roll_no')
                                        ->required()
                                        ->numeric()
                                        ->minValue(1)
                                        ->maxValue(9999)
                                        ->placeholder('Roll number prefix'),
                                ]),
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
