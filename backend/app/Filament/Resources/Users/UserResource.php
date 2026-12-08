<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Staff & PINs';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('staff_id')
                    ->label('Staff ID / Employee Code')
                    ->placeholder('e.g. CSH02')
                    ->required()
                    ->maxLength(32)
                    ->dehydrateStateUsing(fn (string $state): string => strtoupper(trim($state)))
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->email()
                    ->nullable()
                    ->helperText('Optional for cashiers.')
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Select::make('role')
                    ->required()
                    ->options([
                        UserRole::Cashier->value => 'Cashier (POS Checkout & Shifts)',
                        UserRole::Supervisor->value => 'Supervisor (POS Overrides + Shift & Stock Ops)',
                        UserRole::Admin->value => 'Admin (Full System & Terminal Control)',
                    ])
                    ->default(UserRole::Cashier->value),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->default(fn (string $operation): ?string => $operation === 'create' ? User::DEFAULT_PASSWORD : null)
                    ->helperText('Defaults to 1269 for new staff. Leave blank on edit to keep existing password.')
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                TextInput::make('pin_hash')
                    ->label('POS PIN (4–6 digits)')
                    ->password()
                    ->revealable()
                    ->helperText('Leave blank on edit to keep existing PIN.')
                    ->regex('/^\d{4,6}$/')
                    ->formatStateUsing(fn (): ?string => null)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Hash::make($state) : null)
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                Toggle::make('is_active')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('staff_id')
                    ->label('Staff ID')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('role')
                    ->badge()
                    ->color(fn (UserRole $state): string => match ($state) {
                        UserRole::Admin => 'danger',
                        UserRole::Supervisor => 'warning',
                        UserRole::Cashier => 'info',
                    })
                    ->sortable(),
                IconColumn::make('pin_hash')
                    ->label('PIN Set')
                    ->boolean()
                    ->state(fn (User $record): bool => filled($record->pin_hash)),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->options([
                        UserRole::Admin->value => 'Admin',
                        UserRole::Supervisor->value => 'Supervisor',
                        UserRole::Cashier->value => 'Cashier',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->role?->isAdmin() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
