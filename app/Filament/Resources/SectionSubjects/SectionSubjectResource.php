<?php

namespace App\Filament\Resources\SectionSubjects;

use App\Filament\Resources\SectionSubjects\Pages\CreateSectionSubject;
use App\Filament\Resources\SectionSubjects\Pages\EditSectionSubject;
use App\Filament\Resources\SectionSubjects\Pages\ListSectionSubjects;
use App\Filament\Resources\SectionSubjects\Pages\ViewSectionSubject;
use App\Filament\Resources\SectionSubjects\Schemas\SectionSubjectForm;
use App\Filament\Resources\SectionSubjects\Schemas\SectionSubjectInfolist;
use App\Filament\Resources\SectionSubjects\Tables\SectionSubjectsTable;
use App\Models\Branch;
use App\Models\SectionSubject;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SectionSubjectResource extends Resource
{
    protected static ?string $model = SectionSubject::class;

    protected static ?string $modelLabel = 'Section Subject Relation';
    protected static ?string $pluralModelLabel = 'Section Subject Relation';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Academics';
    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return SectionSubjectForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SectionSubjectInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SectionSubjectsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSectionSubjects::route('/'),
            'create' => CreateSectionSubject::route('/create'),
            'view' => ViewSectionSubject::route('/{record}'),
            'edit' => EditSectionSubject::route('/{record}/edit'),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getEloquentQuery()->count();
    }
    
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        $user = Auth::user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        $branchIds = Branch::where('user_id', $user->id)->pluck('id');

        if ($branchIds->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('branch_id', $branchIds);
    }
}
