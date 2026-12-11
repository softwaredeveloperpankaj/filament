<?php

namespace App\Filament\Resources\Subjects\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SubjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Subject Information')
                    ->icon('heroicon-o-book-open')
                    ->schema([
                        Section::make('Subject Details')
                            ->description('Define the subject name, code, and branch assignment.')
                            ->icon('heroicon-o-book-open')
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

                                                    if (! $authUser?->hasAnyRole(['admin', 'super_admin'])) {
                                                        return $query->whereKey([]);
                                                    }
                                                    return $query->where('user_id', $authUser->id);
                                                },
                                            )

                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->placeholder('Select a branch'),
                                    TextInput::make('name')
                                        ->required()
                                        ->placeholder('Subject name'),
                                    TextInput::make('code')
                                        ->required()
                                        ->placeholder('Subject code'),
                                ]),
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
