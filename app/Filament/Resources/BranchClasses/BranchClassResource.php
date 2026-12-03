<?php

namespace App\Filament\Resources\BranchClasses;

use App\Filament\Resources\BranchClasses\Pages\CreateBranchClass;
use App\Filament\Resources\BranchClasses\Pages\EditBranchClass;
use App\Filament\Resources\BranchClasses\Pages\ListBranchClasses;
use App\Filament\Resources\BranchClasses\Pages\ViewBranchClass;
use App\Filament\Resources\BranchClasses\Schemas\BranchClassForm;
use App\Filament\Resources\BranchClasses\Schemas\BranchClassInfolist;
use App\Filament\Resources\BranchClasses\Tables\BranchClassesTable;
use App\Models\Branch;
use App\Models\BranchClass;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class BranchClassResource extends Resource
{
    protected static ?string $model = BranchClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'class';
    protected static ?string $modelLabel = 'Class';
    protected static ?string $pluralModelLabel = 'Classes';

    protected static string|\UnitEnum|null $navigationGroup = 'Academics';
    protected static ?int $navigationSort = 2;
    
    public static function form(Schema $schema): Schema
    {
        return BranchClassForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return BranchClassInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchClassesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ClassSectionsRelationManager::class,
            RelationManagers\SectionSubjectsRelationManager::class
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBranchClasses::route('/'),
            'create' => CreateBranchClass::route('/create'),
            'view' => ViewBranchClass::route('/{record}'),
            'edit' => EditBranchClass::route('/{record}/edit'),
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
