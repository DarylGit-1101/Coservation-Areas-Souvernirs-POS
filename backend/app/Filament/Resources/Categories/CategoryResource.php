<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Resources\Categories\Tables\CategoriesTable;
use App\Models\Category;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return CategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CategoriesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canForceDeleteAny(): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canRestore(Model $record): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function canRestoreAny(): bool
    {
        return auth()->user()?->role?->canManageCatalog() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
