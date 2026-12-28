<?php

declare(strict_types=1);

namespace {{namespace}}Filament\Pages\Auth;

use {{namespace}}Models\User;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * Keeps the name and appearance in the panel. The email address, password and
 * sign-in methods are changed on the shared settings pages, which confirm that
 * it's the owner first.
 */
class EditProfile extends BaseEditProfile
{
    public function defaultForm(Schema $schema): Schema
    {
        return parent::defaultForm($schema)
            ->inlineLabel(false);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Tabs::make('Settings')
                    ->columnSpan(1)
                    ->tabs([
                        Tab::make('Profile')
                            ->schema([
                                $this->getNameFormComponent(),
                                Text::make(fn (): string => "Your email address is {$this->currentEmail()}."),
                                SchemaActions::make([
                                    Action::make('changeEmail')
                                        ->label('Change email address')
                                        ->color('gray')
                                        ->url(fn (): string => route('settings.profile.edit')),
                                ]),
                            ]),
                        Tab::make('Security')
                            ->schema([
                                Text::make('Change your password, and manage your authenticator apps, passkeys and recovery codes.'),
                                SchemaActions::make([
                                    Action::make('manageSecurity')
                                        ->label('Open security settings')
                                        ->color('gray')
                                        ->url(fn (): string => route('settings.security.edit')),
                                ]),
                            ]),
                        Tab::make('Appearance')
                            ->schema([
                                View::make('filament.user-security.appearance'),
                            ]),
                    ]),
            ]);
    }

    private function currentEmail(): string
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user->email;
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                SchemaActions::make($this->getFormActions())
                    ->extraAttributes(['style' => 'margin-top: 1.5rem'])
                    ->alignment($this->getFormActionsAlignment())
                    ->fullWidth($this->hasFullWidthFormActions())
                    ->sticky((! static::isSimple()) && $this->areFormActionsSticky())
                    ->key('form-actions'),
            ]);
    }
}
