<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Support\Money;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        $currency = Money::currencyCode();

        return $schema
            ->components([
                Section::make('Product Details')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(150),
                        Select::make('category_id')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload(),
                        Textarea::make('description')
                            ->rows(2)
                            ->columnSpanFull(),
                        TextInput::make('tax_rate_bps')
                            ->label('Tax Override (bps)')
                            ->helperText('Leave blank to use shop default. Example: 600 = 6.00%')
                            ->integer()
                            ->minValue(0),
                        Toggle::make('track_inventory')
                            ->default(true),
                        Toggle::make('is_favorite')
                            ->label('Pin to POS Favorites')
                            ->default(false),
                        Toggle::make('is_active')
                            ->default(true),
                    ]),

                Section::make('Variants & Pricing (SKUs)')
                    ->description('Every sellable item needs at least one variant (use "Default" for simple products). Prices are tax-inclusive.')
                    ->schema([
                        Repeater::make('variants')
                            ->relationship()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(3)
                            ->schema([
                                TextInput::make('name')
                                    ->label('Variant Name')
                                    ->default('Default')
                                    ->required()
                                    ->maxLength(100),
                                TextInput::make('sku')
                                    ->label('SKU')
                                    ->required()
                                    ->maxLength(64),
                                TextInput::make('barcode')
                                    ->label('Barcode / QR')
                                    ->maxLength(64),
                                TextInput::make('price_cents')
                                    ->label('Selling Price')
                                    ->prefix($currency)
                                    ->required()
                                    ->placeholder('0.00')
                                    ->regex('/^\d+(?:\.\d{1,2})?$/')
                                    ->formatStateUsing(fn (?int $state): string => Money::centsToDecimal($state))
                                    ->dehydrateStateUsing(fn (string|int|null $state): int => Money::decimalToCents($state)),
                                TextInput::make('cost_cents')
                                    ->label('Unit Cost (COGS)')
                                    ->prefix($currency)
                                    ->default('0.00')
                                    ->required()
                                    ->placeholder('0.00')
                                    ->regex('/^\d+(?:\.\d{1,2})?$/')
                                    ->formatStateUsing(fn (?int $state): string => Money::centsToDecimal($state))
                                    ->dehydrateStateUsing(fn (string|int|null $state): int => Money::decimalToCents($state)),
                                TextInput::make('low_stock_threshold')
                                    ->label('Low Stock Alert')
                                    ->integer()
                                    ->minValue(0)
                                    ->default(5)
                                    ->required(),
                                Toggle::make('is_active')
                                    ->default(true),
                            ]),
                    ]),
            ]);
    }
}
