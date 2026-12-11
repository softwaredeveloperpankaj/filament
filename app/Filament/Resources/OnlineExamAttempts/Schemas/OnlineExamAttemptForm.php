<?php

namespace App\Filament\Resources\OnlineExamAttempts\Schemas;

use App\Enums\AttemptStatus;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OnlineExamAttemptForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Online Exam Attempt Information')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->schema([
                        Section::make('Attempt Info (Read-Only)')
                            ->icon('heroicon-o-information-circle')
                            ->description('Basic attempt details cannot be edited — they are system-generated.')
                            ->schema([
                                Grid::make([
                                    'default' => 1,
                                    'sm' => 2,
                                    'lg' => 3,
                                ])->schema([
                                    TextInput::make('entry.student.name')
                                        ->label('Student')
                                        ->disabled()
                                        ->dehydrated(false),

                                    TextInput::make('examSubject.subject.name')
                                        ->label('Subject')
                                        ->disabled()
                                        ->dehydrated(false),
                                ]),
                            ])
                            ->collapsible(),

                        Section::make('Manual Override')
                            ->icon('heroicon-o-adjustments-horizontal')
                            ->description('Only adjust these fields for dispute resolution or technical issue correction.')
                            ->schema([
                                Grid::make([
                                    'default' => 1,
                                    'sm' => 2,
                                    'lg' => 3,
                                ])->schema([

                                    Select::make('status')
                                        ->label('Status')
                                        ->options(AttemptStatus::forFilamentSelect())
                                        ->required()
                                        ->helperText('Changing status manually should be logged/audited.'),

                                    TextInput::make('total_obtained')
                                        ->label('Total Obtained (Manual Override)')
                                        ->numeric()
                                        ->minValue(0)
                                        ->helperText('Overrides auto-calculated score. Use with caution.'),
                                ]),
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
