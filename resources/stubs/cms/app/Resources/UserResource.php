<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Actions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Operation;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Keyring\Changes\AuthenticatorChanges;
use Keyring\Facades\Keyring;
use Keyring\Factors\Totp;
use Keyring\Rules\UnreservedAddress;
use Keyring\Sessions\Sessions;
use Keyring\Support\PasswordRules;
use Keyring\WebAuthn\Profile;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('User Information')
                    ->columns(1)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->email()
                            ->required()
                            ->maxLength(255)
                            ->mutateStateForValidationUsing(self::normalizeEmail(...))
                            ->dehydrateStateUsing(self::normalizeEmail(...))
                            ->unique(ignoreRecord: true)
                            ->rule(
                                fn (): UnreservedAddress => new UnreservedAddress,
                                fn (?User $record, ?string $state): bool => self::normalizeEmail($state) !== $record?->email,
                            )
                            ->disabled(fn (?User $record): bool => $record !== null && self::isCurrentUser($record))
                            ->helperText(fn (?User $record): ?string => $record !== null && self::isCurrentUser($record)
                                ? 'Change your own email address in your account settings.'
                                : null),
                        TextInput::make('password')
                            ->password()
                            ->required()
                            ->autocomplete('new-password')
                            ->visibleOn(Operation::Create)
                            ->rules(fn (Get $get): array => self::newPasswordRules($get('name'), $get('email')))
                            ->dehydrateStateUsing(fn (string $state): string => Hash::make(PasswordRules::normalize($state))),
                        SchemaActions::make([
                            Actions\Action::make('sendPasswordResetLink')
                                ->label('Send password reset link')
                                ->requiresConfirmation()
                                ->color('gray')
                                ->action(fn (User $record) => self::sendPasswordResetLink($record)),
                        ])
                            ->key('password-actions')
                            ->visibleOn(Operation::Edit),
                    ]),
                Section::make('Security administration')
                    ->visible(fn (?User $record): bool => $record !== null && ! self::isCurrentUser($record))
                    ->schema([
                        SchemaActions::make([
                            self::resetFactorAction('resetTwoFactorAuthentication', 'Reset 2FA', Totp::KEY),
                            self::resetFactorAction('resetPasskeys', 'Reset passkeys', Profile::PASSKEY),
                        ])->key('security-actions'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // One query for the page, where $user->keyring would run one per row.
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withExists([
                'authenticators as has_totp' => fn (Builder $query): Builder => self::whereFactor($query, Totp::KEY),
                'authenticators as has_passkey' => fn (Builder $query): Builder => self::whereFactor($query, Profile::PASSKEY),
            ]))
            ->columns([
                Tables\Columns\TextColumn::make('name'),
                Tables\Columns\TextColumn::make('email'),
                self::factorColumn('has_totp', '2FA'),
                self::factorColumn('has_passkey', 'Passkeys'),
                Tables\Columns\TextColumn::make('created_at'),
                Tables\Columns\TextColumn::make('updated_at'),
            ])
            ->filters([
                //
            ])
            ->actions([
                Actions\EditAction::make(),
                self::resetFactorAction('resetTwoFactorAuthentication', 'Reset 2FA', Totp::KEY),
            ])
            ->checkIfRecordIsSelectableUsing(fn (User $record): bool => ! self::isCurrentUser($record))
            ->bulkActions([
                Actions\BulkActionGroup::make([
                    Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function isCurrentUser(User $user): bool
    {
        return auth()->id() === $user->getKey();
    }

    public static function hasFactor(User $user, string $factor): bool
    {
        $loaded = $user->getAttributes()["has_{$factor}"] ?? null;

        return $loaded !== null
            ? (bool) $loaded
            : self::whereFactor($user->authenticators()->getQuery(), $factor)->exists();
    }

    /**
     * Take away every authenticator of one factor, for someone who lost it.
     */
    public static function resetFactor(User $user, string $factor): void
    {
        abort_if(self::isCurrentUser($user), 403);

        // First, so nobody still signed in as them can add another meanwhile.
        app(Sessions::class)->signOutEverywhere($user);
        app(AuthenticatorChanges::class)->forceRemoveFactor($user, $factor);
    }

    /**
     * Save an admin's changes. A new email address hasn't been confirmed by
     * anyone, so it has to be verified before it signs in again.
     *
     * @param  array<string, mixed>  $data
     */
    public static function updateUser(User $user, array $data): void
    {
        $user->fill($data);

        if (! $user->isDirty('email')) {
            $user->save();

            return;
        }

        abort_if(self::isCurrentUser($user), 403);

        $user->setAttribute('email_verified_at', null);

        Keyring::withoutProtection(fn (): bool => $user->save(), reason: 'Changed by an admin in Filament');

        $user->sendEmailVerificationNotification();
    }

    public static function sendPasswordResetLink(User $user): void
    {
        $broker = config('keyring.passwords.broker');
        $status = Password::broker(is_string($broker) ? $broker : null)->sendResetLink(['email' => $user->email]);

        $notification = Notification::make()->title(__($status));

        ($status === Password::RESET_LINK_SENT ? $notification->success() : $notification->danger())->send();
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    private static function resetFactorAction(string $name, string $label, string $factor): Actions\Action
    {
        return Actions\Action::make($name)
            ->label($label)
            ->requiresConfirmation()
            ->modalDescription('This signs the user out everywhere.')
            ->color('warning')
            ->visible(fn (User $record): bool => ! self::isCurrentUser($record) && self::hasFactor($record, $factor))
            ->action(fn (User $record) => self::resetFactor($record, $factor));
    }

    private static function factorColumn(string $name, string $label): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(fn (bool $state): string => $state ? 'Enabled' : 'Not set up')
            ->badge()
            ->color(fn (bool $state): string => $state ? 'success' : 'gray');
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>
     */
    private static function whereFactor(Builder $query, string $factor): Builder
    {
        return $query->where('factor', $factor)->whereNotNull('confirmed_at');
    }

    private static function normalizeEmail(?string $state): ?string
    {
        return $state === null ? null : Keyring::normalizeUsername($state);
    }

    /**
     * Keyring's rules for a new password. The form has one password field, so
     * nothing confirms it.
     *
     * @return list<mixed>
     */
    private static function newPasswordRules(mixed ...$context): array
    {
        return array_values(array_filter(
            PasswordRules::for(context: array_values($context)),
            fn (mixed $rule): bool => $rule !== 'confirmed',
        ));
    }
}
