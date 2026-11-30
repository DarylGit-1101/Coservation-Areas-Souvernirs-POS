<?php

namespace App\Filament\Resources\StockMovements\Tables;

use App\Enums\StockMovementReason;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StockMovementsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Occurred')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('productVariant.product.name')
                    ->label('Product')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('productVariant.sku')
                    ->label('SKU')
                    ->searchable(),
                TextColumn::make('quantity_delta')
                    ->label('Delta')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "+{$state}" : (string) $state)
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger')
                    ->sortable(),
                TextColumn::make('reason')
                    ->badge()
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Recorded By')
                    ->placeholder('System'),
                TextColumn::make('notes')
                    ->limit(40)
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('reason')
                    ->options(collect(StockMovementReason::cases())->mapWithKeys(
                        fn (StockMovementReason $case): array => [$case->value => str($case->value)->replace('_', ' ')->title()->toString()]
                    )->all()),
            ]);
    }
}
