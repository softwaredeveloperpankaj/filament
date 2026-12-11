<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('User Profile')
                    ->icon('heroicon-o-user')
                    ->schema([
                        Section::make('User Information')
                            ->icon('heroicon-o-identification')
                            ->columns([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->schema([
                                TextEntry::make('name')
                                    ->weight('semibold'),
                                TextEntry::make('email')
                                    ->label('Email address')
                                    ->icon('heroicon-m-envelope'),

                                TextEntry::make('roles')
                                    ->label('Roles')
                                    ->badge()
                                    ->getStateUsing(fn ($record) => $record->getRoleNames()->first() ?? 'User')
                                    ->color(fn ($state) => match ($state) {
                                        'super_admin' => 'danger',
                                        'admin' => 'success',
                                        'teacher' => 'info',
                                        default => 'secondary',
                                    })
                                    ->formatStateUsing(fn ($state) => str($state)->replace('_', ' ')->title()),

                                TextEntry::make('created_at')
                                    ->label('Account Created')
                                    ->dateTime('d M Y, h:i A')
                                    ->placeholder('-'),
                            ])
                            ->collapsible(),

                        Section::make('Teacher Profile Details')
                            ->icon('heroicon-o-academic-cap')
                            ->columns([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->visible(fn ($record) => $record?->hasRole('teacher') ?? false)
                            ->schema([
                                TextEntry::make('employee_id')
                                    ->label('Employee ID')
                                    ->icon('heroicon-m-identification')
                                    ->badge()
                                    ->color('primary')
                                    ->iconColor('primary')
                                    ->copyable()
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.branch.name')
                                    ->label('Branch')
                                    ->weight('bold')
                                    ->color('primary')
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.phone')
                                    ->label('Phone Number')
                                    ->icon('heroicon-m-phone')
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.date_of_birth')
                                    ->label('Date of Birth')
                                    ->date('d M Y')
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.gender')
                                    ->label('Gender')
                                    ->formatStateUsing(fn ($state) => ucfirst($state))
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.specialization')
                                    ->label('Subject Specialization')
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.qualification')
                                    ->label('Qualification')
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.joining_date')
                                    ->label('Joining Date')
                                    ->date('d M Y')
                                    ->placeholder('-'),

                                TextEntry::make('teacherProfile.salary')
                                    ->label('Monthly Salary')
                                    ->money('INR')
                                    ->placeholder('-'),
                            ])
                            ->collapsible(),

                        Section::make('Subjects Assigned to Teacher')
                            ->icon('heroicon-o-book-open')
                            ->schema([
                                TextEntry::make('teacherProfile.subjects')
                                    ->label('Subjects')
                                    ->placeholder('-')
                                    ->weight('bold')
                                    ->color('primary')
                                    ->state(fn ($record) => $record?->teacherProfile?->subjects
                                        ? $record->teacherProfile->subjects
                                            ->map(fn ($subject) => "{$subject->name} ({$subject->code})")
                                            ->toArray()
                                        : []
                                    )
                                    ->listWithLineBreaks()
                                    ->bulleted(),
                            ])
                            ->collapsible(),

                        Section::make('Profile Photo')
                            ->icon('heroicon-o-photo')
                            ->visible(fn ($record) => $record?->hasRole('teacher') ?? false)
                            ->schema([
                                ImageEntry::make('teacherProfile.profile_photo')
                                    ->disk('public')
                                    ->imageHeight(160)
                                    ->imageWidth(160)
                                    ->square()
                                    ->state(function ($record) {
                                        $photo = $record->teacherProfile?->profile_photo;
                                        // If photo exists, return it. If not, generate a dynamic UI initial avatar line
                                        return $photo ?: 'https://ui-avatars.com/api/?name=' . urlencode($record->name) . '&color=7F9CF5&background=EBF4FF';
                                    }),
                            ])
                            ->collapsible(),

                        Section::make('Employment Status')
                            ->icon('heroicon-o-check-badge')
                            ->visible(fn ($record) => $record?->hasRole('teacher') ?? false)
                            ->schema([
                                TextEntry::make('teacherProfile.status')
                                    ->badge()
                                    ->color(fn ($state) => match ($state) {
                                        'active' => 'success',
                                        'inactive' => 'danger',
                                        'on_leave' => 'warning',
                                        default => 'secondary',
                                    })
                                    ->formatStateUsing(fn ($state) => str($state)->replace('_', ' ')->title()),
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
