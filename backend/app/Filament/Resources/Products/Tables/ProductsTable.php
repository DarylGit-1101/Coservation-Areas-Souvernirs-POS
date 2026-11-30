<?php

namespace App\Filament\Resources\Products\Tables;

use App\Models\Product;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'category',
                'variants' => fn ($q) => $q->withSum('stockMovements', 'quantity_delta'),
            ]))
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->badge()
                    ->sortable(),
                TextColumn::make('variants_count')
                    ->counts('variants')
                    ->label('SKUs')
                    ->sortable(),
                TextColumn::make('price_range')
                    ->label('Price')
                    ->state(function (Product $record): string {
                        $prices = $record->variants->pluck('price_cents');
                        if ($prices->isEmpty()) {
                            return '—';
                        }

                        $min = (int) $prices->min();
                        $max = (int) $prices->max();

                        return $min === $max
                            ? Money::format($min)
                            : Money::format($min).' – '.Money::format($max);
                    }),
                TextColumn::make('total_stock')
                    ->label('Stock On Hand')
                    ->badge()
                    ->state(function (Product $record): string {
                        if (! $record->track_inventory) {
                            return 'Untracked';
                        }

                        $total = (int) $record->variants->sum(fn ($v) => (int) ($v->stock_movements_sum_quantity_delta ?? 0));

                        return (string) $total;
                    })
                    ->color(function (Product $record): string {
                        if (! $record->track_inventory) {
                            return 'gray';
                        }

                        $hasLow = $record->variants->contains(function ($v): bool {
                            $stock = (int) ($v->stock_movements_sum_quantity_delta ?? 0);

                            return $stock <= $v->low_stock_threshold;
                        });

                        return $hasLow ? 'warning' : 'success';
                    }),
                IconColumn::make('is_favorite')
                    ->label('Fav')
                    ->boolean()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->relationship('category', 'name'),
                TernaryFilter::make('is_favorite')
                    ->label('Favorites'),
                TernaryFilter::make('is_active')
                    ->label('Active'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
