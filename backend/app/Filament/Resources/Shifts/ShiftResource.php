<?php

namespace App\Filament\Resources\Shifts;

use App\Enums\ShiftStatus;
use App\Filament\Resources\Shifts\Pages\ListShifts;
use App\Models\Shift;
use App\Support\Money;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Sales & Shifts';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('device.name')
                    ->label('Register / Device')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('openedBy.name')
                    ->label('Opened By'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (ShiftStatus $state): string => $state === ShiftStatus::Open ? 'info' : 'gray'),
                TextColumn::make('opening_float_cents')
                    ->label('Opening Float')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                TextColumn::make('expected_cash_cents')
                    ->label('Expected Cash')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                TextColumn::make('counted_cash_cents')
                    ->label('Counted Cash')
                    ->formatStateUsing(fn (?int $state): string => Money::format($state)),
                TextColumn::make('variance_cents')
                    ->label('Variance')
                    ->badge()
                    ->formatStateUsing(fn (?int $state): string => Money::format($state))
                    ->color(fn (?int $state): string => match (true) {
                        $state === null => 'gray',
                        $state === 0 => 'success',
                        $state < 0 => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('opened_at')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('closed_at')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('Open')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        ShiftStatus::Open->value => 'Open',
                        ShiftStatus::Closed->value => 'Closed',
                    ]),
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
            'index' => ListShifts::route('/'),
        ];
    }
}
