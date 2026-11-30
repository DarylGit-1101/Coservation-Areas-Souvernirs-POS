<?php

namespace App\Filament\Resources\StockMovements\Schemas;

use App\Enums\StockMovementReason;
use App\Models\ProductVariant;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class StockMovementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('product_variant_id')
                    ->label('Product Variant (SKU)')
                    ->required()
                    ->searchable()
                    ->preload()
                    ->options(fn (): array => ProductVariant::query()
                        ->with('product')
                        ->where('is_active', true)
                        ->get()
                        ->mapWithKeys(fn (ProductVariant $v): array => [
                            $v->id => "{$v->product?->name} — {$v->name} ({$v->sku})",
                        ])
                        ->all()),
                Select::make('reason')
                    ->required()
                    ->options([
                        StockMovementReason::Restock->value => 'Restock / Delivery (+)',
                        StockMovementReason::Adjustment->value => 'Manual Adjustment (+/-)',
                        StockMovementReason::Stocktake->value => 'Stocktake Correction (+/-)',
                        StockMovementReason::Damaged->value => 'Damaged (-)',
                        StockMovementReason::Lost->value => 'Lost / Shrinkage (-)',
                    ])
                    ->default(StockMovementReason::Restock->value),
                TextInput::make('quantity_delta')
                    ->label('Quantity Change (+/-)')
                    ->helperText('Positive to add stock (e.g. +20), negative to deduct stock (e.g. -2). Cannot be 0.')
                    ->integer()
                    ->notIn([0])
                    ->required(),
                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }
}
