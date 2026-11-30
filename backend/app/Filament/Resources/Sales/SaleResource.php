<?php

namespace App\Filament\Resources\Sales;

use App\Enums\SaleStatus;
use App\Filament\Resources\Sales\Pages\ListSales;
use App\Models\Sale;
use App\Support\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SaleResource extends Resource
{
    protected static ?string $model = Sale::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Sales & Shifts';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sold_at', 'desc')
            ->columns([
                TextColumn::make('receipt_number')
                    ->label('Receipt #')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sold_at')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('device.code')
                    ->label('Device')
                    ->badge(),
                TextColumn::make('cashier.name')
                    ->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (SaleStatus $state): string => match ($state) {
                        SaleStatus::Completed => 'success',
                        SaleStatus::Voided => 'danger',
                        SaleStatus::PartiallyRefunded, SaleStatus::Refunded => 'warning',
                    }),
                TextColumn::make('grand_total_cents')
                    ->label('Grand Total')
                    ->formatStateUsing(fn (int $state, Sale $record): string => Money::format($state, $record->currency_code))
                    ->sortable(),
                TextColumn::make('donation_cents')
                    ->label('Donation')
                    ->formatStateUsing(fn (int $state, Sale $record): string => Money::format($state, $record->currency_code))
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('sync_discrepancy')
                    ->label('Discrepancy')
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedExclamationTriangle)
                    ->trueColor('warning')
                    ->falseIcon(Heroicon::OutlinedCheckCircle)
                    ->falseColor('success'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(SaleStatus::cases())->mapWithKeys(
                        fn (SaleStatus $case): array => [$case->value => str($case->value)->replace('_', ' ')->title()->toString()]
                    )->all()),
                TernaryFilter::make('sync_discrepancy')
                    ->label('Sync Discrepancy'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSales::route('/'),
        ];
    }
}
