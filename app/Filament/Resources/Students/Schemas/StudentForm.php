<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Filament\Resources\Students\Concerns\BuildsDynamicFormFields;
use App\Models\Branch;
use App\Models\BranchClass;
use App\Models\ClassSection;
use App\Models\FormTemplate;
use App\Services\StudentRollNumberAllocator;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class StudentForm
{
    use BuildsDynamicFormFields;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Student Information')
                    ->icon('heroicon-o-academic-cap')
                    ->schema([
                        Section::make('Branch & Class')
                            ->icon('heroicon-o-building-office-2')
                            ->schema([
                                Select::make('branch_id')
                                    ->label('Branch')
                                    ->options(function () {
                                        $user = Auth::user();

                                        if ($user?->hasRole('super_admin')) {
                                            return Branch::pluck('name', 'id');
                                        }

                                        return $user
                                            ? Branch::where('user_id', $user->id)->pluck('name', 'id')
                                            : [];
                                    })
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($set) {
                                        $set('branch_class_id', null);
                                        $set('section_id', null);
                                        $set('form_template_id', null);
                                        $set('academic_year', null);
                                    }),

                                Select::make('branch_class_id')
                                    ->label('Class')
                                    ->options(
                                        fn($get) =>
                                        $get('branch_id')
                                            ? BranchClass::where('branch_id', $get('branch_id'))->pluck('name', 'id')
                                            : []
                                    )
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($set) {
                                        $set('section_id', null);
                                        $set('form_template_id', null);
                                    }),

                                Select::make('section_id')
                                    ->label('Section')
                                    ->options(
                                        fn($get) =>
                                        $get('branch_class_id')
                                            ? ClassSection::where('branch_class_id', $get('branch_class_id'))
                                            ->with('section')
                                            ->get()
                                            ->pluck('section.name', 'section_id')
                                            : []
                                    )
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($set) {
                                        $set('form_template_id', null);
                                    }),

                                Select::make('form_template_id')
                                    ->label('Form Template')
                                    ->options(function ($get) {
                                        if (blank($get('section_id')) || blank($get('branch_id'))) {
                                            return [];
                                        }

                                        return FormTemplate::query()
                                            ->where('branch_id', $get('branch_id'))
                                            ->where('status', 'published')
                                            ->where('is_active', true)
                                            ->pluck('name', 'id');
                                    })
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, $set, $get) {
                                        $set('form_data', static::mergeDynamicFormDefaults(
                                            $get('form_data') ?? [],
                                            (int) $state
                                        ));

                                        $set('academic_year', $get('academic_year') ?: now()->year . '-' . now()->addYear()->format('y'));
                                    }),

                                TextInput::make('academic_year')
                                    ->label('Academic Year')
                                    ->default(now()->year . '-' . now()->addYear()->format('y'))
                                    ->required()
                                    ->live(debounce: 400)
                                    ->dehydrated(true)
                                    ->placeholder('20__ - __'),

                                TextEntry::make('roll_no')
                                    ->label('Roll Number')
                                    ->placeholder('Assigned on save')
                                    ->state(function ($livewire, $record) {
                                        $data = $livewire->data;
                                        $user = Auth::user();
                                        if (!$user || (!$user->hasRole('super_admin') &&
                                            !Branch::where('user_id', $user->id)->whereKey($data['branch_id'] ?? null)->exists())) {
                                            return null;
                                        }
                                        if ($record && !request()->hasHeader('X-Livewire')) {
                                            return $record->roll_no;
                                        }

                                        return app(StudentRollNumberAllocator::class)
                                            ->previewRollNumber($data, $record);
                                    })
                                    ->helperText('Estimated alphabetical position. Final number assigned on save.')
                                    ->dehydrated(false),
                            ])
                            ->columns([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->collapsible(),

                        Section::make('More Details')
                            ->icon('heroicon-o-clipboard-document-list')
                            ->key(fn($get) => 'student-fields-' . ($get('form_template_id') ?? 'none'))
                            ->schema(fn($get) => static::getDynamicFormComponents($get('form_template_id')) ?: [
                                TextEntry::make('hint')
                                    ->hiddenLabel()
                                    ->default('Select a branch and form template above to load more fields.'),
                            ])
                            ->statePath('form_data')
                            ->columns([
                                'default' => 1,
                                'sm' => 2,
                                'lg' => 3,
                            ])
                            ->collapsible(),
                    ])
                    ->columnSpanFull()
                    ->collapsible(),
            ]);
    }
}
