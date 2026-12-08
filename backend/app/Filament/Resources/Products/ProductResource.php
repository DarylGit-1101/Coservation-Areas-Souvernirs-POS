<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Models\Product;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductsTable::configure($table);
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
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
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
