<?php

namespace App\Filament\Resources\Users;

use App\Domain\System\Services\AuditLogger;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use App\Support\Labels;
use App\Support\Security\AdminSecurity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Configuración';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'Usuarios y roles';

    protected static ?string $recordTitleAttribute = 'name';

    public const STATUSES = ['active' => 'Activo', 'disabled' => 'Desactivado'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre')->required()->maxLength(120),
            TextInput::make('email')->label('Correo')->email()->required()->maxLength(190)
                ->unique(ignoreRecord: true),
            TextInput::make('password')->label('Contraseña')->password()->revealable()
                ->rule(Password::default())
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state))
                ->dehydrateStateUsing(fn (string $state) => Hash::make($state))
                ->helperText('Mínimo 12 caracteres, con letras y números. Déjala vacía para no cambiarla.'),
            // Nadie cambia su propio estado ni sus roles (evita quedarse fuera o darse más permisos)
            Select::make('status')->label('Estado')->options(self::STATUSES)->default('active')->required()
                ->disabled(fn (?User $record) => self::isSelf($record))->dehydrated(fn (?User $record) => ! self::isSelf($record)),
            // Solo un superadministrador puede asignar el rol de superadministrador
            Select::make('roles')->label('Roles')
                ->relationship('roles', 'name', modifyQueryUsing: fn (Builder $query) => auth()->user()?->hasRole('super-admin')
                    ? $query : $query->where('name', '!=', 'super-admin'))
                ->disabled(fn (?User $record) => self::isSelf($record))
                ->getOptionLabelFromRecordUsing(fn ($record) => Labels::role($record->name))
                ->multiple()->preload()->required()
                ->helperText('Los permisos se definen por rol. Un usuario sin rol no puede entrar al panel.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo')->searchable(),
                TextColumn::make('roles.name')->label('Roles')->badge()->formatStateUsing(fn (string $state) => Labels::role($state)),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'active' ? 'success' : 'gray'),
                IconColumn::make('app_authentication_secret')->label('Dos pasos')->boolean()
                    ->state(fn (User $record) => AdminSecurity::hasMfa($record))
                    ->tooltip(fn (User $record) => AdminSecurity::mfaRequiredFor($record) ? 'Obligatoria para este usuario' : 'Opcional para este usuario'),
                TextColumn::make('last_login_at')->label('Último ingreso')->dateTime('d-m-Y H:i')->sortable(),
                TextColumn::make('created_at')->label('Creado')->dateTime('d-m-Y H:i')->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(self::STATUSES),
                SelectFilter::make('roles')->label('Rol')->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn ($record) => Labels::role($record->name)),
            ])
            ->recordActions([
                EditAction::make(),
                // Para quien perdió el teléfono y sus códigos de recuperación: al entrar deberá configurarla de nuevo
                Action::make('reset_mfa')->label('Restablecer dos pasos')->icon(Heroicon::OutlinedKey)->color('warning')
                    ->visible(fn (User $record) => AdminSecurity::hasMfa($record) && ! self::isSelf($record) && (auth()->user()?->can('update', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Restablecer verificación en dos pasos')
                    ->modalDescription('Se borra la app de autenticación y los códigos de recuperación de este usuario. Si su rol la exige, deberá configurarla otra vez al entrar. Hazlo solo después de confirmar su identidad por otro medio.')
                    ->modalSubmitActionLabel('Restablecer')
                    ->action(function (User $record) {
                        $record->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
                        app(AuditLogger::class)->record('User.mfa_reset', $record);
                        Notification::make()->title('Verificación en dos pasos restablecida')->success()->send();
                    }),
            ]);
    }

    private static function isSelf(?User $record): bool
    {
        return $record !== null && $record->is(auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
