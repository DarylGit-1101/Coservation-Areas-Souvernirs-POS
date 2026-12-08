<?php

namespace App\Filament\Resources\ShopSettings;

use App\Enums\TaxMode;
use App\Filament\Resources\ShopSettings\Pages\EditShopSetting;
use App\Filament\Resources\ShopSettings\Pages\ListShopSettings;
use App\Models\ShopSetting;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ShopSettingResource extends Resource
{
    protected static ?string $model = ShopSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Shop Settings';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('shop_name')
                    ->required()
                    ->maxLength(150),
                TextInput::make('currency_code')
                    ->required()
                    ->length(3)
                    ->helperText('3-letter ISO currency code (e.g. MYR, USD, SGD).'),
                Select::make('tax_mode')
                    ->required()
                    ->options([
                        TaxMode::Inclusive->value => 'Tax-Inclusive (prices include tax)',
                        TaxMode::Exclusive->value => 'Tax-Exclusive (tax added at checkout)',
                        TaxMode::None->value => 'No Tax',
                    ]),
                TextInput::make('default_tax_rate_bps')
                    ->label('Default Tax Rate (basis points)')
                    ->helperText('Integer basis points: 0 = 0%, 600 = 6.00%, 800 = 8.00%.')
                    ->integer()
                    ->minValue(0)
                    ->required(),
                Textarea::make('receipt_header')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('receipt_footer')
                    ->rows(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('shop_name'),
                TextColumn::make('currency_code')->badge(),
                TextColumn::make('tax_mode')->badge(),
                TextColumn::make('default_tax_rate_bps')
                    ->label('Default Tax')
                    ->formatStateUsing(fn (int $state): string => Money::formatBps($state)),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->role?->isAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return ShopSetting::query()->doesntExist();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShopSettings::route('/'),
            'edit' => EditShopSetting::route('/{record}/edit'),
        ];
    }
}
