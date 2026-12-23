<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\Audit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('admin.users.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.users.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('admin.users.fields.name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label(__('admin.users.fields.email'))
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state) => mb_strtolower(trim((string) $state))),
                Select::make('organisation_id')
                    ->label(__('admin.users.fields.organisation'))
                    ->relationship('organisation', 'name')
                    ->searchable()
                    ->preload(),
                Toggle::make('is_super_admin')
                    ->label(__('admin.users.fields.is_super_admin'))
                    ->helperText(__('admin.users.fields.is_super_admin_help'))
                    // Nobody can remove their own admin rights here (no lock-out by accident).
                    ->disabled(fn (?User $record) => $record !== null && $record->is(auth()->user())),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.users.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('admin.users.fields.email'))
                    ->searchable(),
                TextColumn::make('organisation.name')
                    ->label(__('admin.users.fields.organisation'))
                    ->placeholder('–'),
                IconColumn::make('is_super_admin')
                    ->label(__('admin.users.fields.is_super_admin'))
                    ->boolean(),
                IconColumn::make('two_factor_confirmed_at')
                    ->label(__('admin.users.fields.two_factor'))
                    ->state(fn (User $record) => $record->hasConfirmedTwoFactor())
                    ->boolean(),
                TextColumn::make('deactivated_at')
                    ->label(__('admin.users.fields.status'))
                    ->state(fn (User $record) => match (true) {
                        $record->isDeactivated() => __('admin.users.status.deactivated'),
                        ! $record->isActivated() => __('admin.users.status.not_activated'),
                        default => __('admin.users.status.active'),
                    })
                    ->badge()
                    ->color(fn (User $record) => match (true) {
                        $record->isDeactivated() => 'danger',
                        ! $record->isActivated() => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('created_at')
                    ->label(__('admin.users.fields.created_at'))
                    ->date('d.m.Y')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_super_admin')
                    ->label(__('admin.users.fields.is_super_admin')),
                TernaryFilter::make('deactivated_at')
                    ->label(__('admin.users.filters.deactivated'))
                    ->nullable(),
            ])
            ->recordActions([
                EditAction::make(),
                static::sendPasswordResetAction(),
                static::copyActivationLinkAction(),
                Action::make('deactivate')
                    ->label(__('admin.users.actions.deactivate'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('admin.users.actions.deactivate_description'))
                    ->visible(fn (User $record) => ! $record->isDeactivated() && ! $record->is(auth()->user()))
                    ->action(function (User $record): void {
                        static::deactivate($record);
                        Notification::make()->title(__('admin.users.notifications.deactivated'))->success()->send();
                    }),
                Action::make('reactivate')
                    ->label(__('admin.users.actions.reactivate'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => $record->isDeactivated())
                    ->action(function (User $record): void {
                        $record->forceFill(['deactivated_at' => null])->save();
                        Audit::log('user.reactivated', $record, ['via' => 'admin']);
                        Notification::make()->title(__('admin.users.notifications.reactivated'))->success()->send();
                    }),
            ]);
    }

    public static function sendPasswordResetAction(): Action
    {
        return Action::make('sendPasswordReset')
            ->label(__('admin.users.actions.send_password_reset'))
            ->icon(Heroicon::OutlinedEnvelope)
            ->requiresConfirmation()
            ->visible(fn (User $record) => ! $record->isDeactivated())
            ->action(function (User $record): void {
                $status = Password::sendResetLink(['email' => $record->email]);
                Notification::make()->title(__($status))->info()->send();
            });
    }

    /**
     * «Aktivierungslink kopieren» (D-093): only for accounts never used, or
     * the link would let whoever holds it take over the account. The link is
     * shown once, in a notification that stays until it is closed.
     */
    public static function copyActivationLinkAction(): Action
    {
        return Action::make('copyActivationLink')
            ->label(__('admin.users.actions.copy_activation_link'))
            ->icon(Heroicon::OutlinedLink)
            ->requiresConfirmation()
            ->modalDescription(__('admin.users.actions.copy_activation_link_description'))
            ->visible(fn (User $record) => ! $record->isActivated() && ! $record->isDeactivated())
            ->action(function (User $record): void {
                // Checked again: the account may have been used since the page loaded.
                $record->refresh();

                if ($record->isActivated() || $record->isDeactivated()) {
                    Notification::make()->title(__('admin.users.notifications.already_activated'))->danger()->send();

                    return;
                }

                $url = route('activation.show', ['token' => Password::broker('activation')->createToken($record), 'email' => $record->email]);
                $expires = now()->addMinutes((int) config('auth.passwords.activation.expire'));

                Audit::log('user.activation_link_copied', $record, ['via' => 'admin']);

                Notification::make()
                    ->title(__('admin.users.notifications.activation_link', ['email' => $record->email]))
                    ->body(new HtmlString(
                        '<p>'.e(__('admin.users.notifications.activation_link_body', ['date' => $expires->isoFormat('L LT')])).'</p>'
                        .'<p class="mt-2 break-all font-mono text-xs" data-test="activation-link">'.e($url).'</p>'
                    ))
                    ->persistent()
                    ->actions([
                        Action::make('copy')
                            ->label(__('admin.users.notifications.activation_link_copy'))
                            ->icon(Heroicon::OutlinedClipboard)
                            ->alpineClickHandler('window.navigator.clipboard.writeText('.Js::from($url).')'),
                    ])
                    ->success()
                    ->send();
            });
    }

    /**
     * Deactivate globally and end all sessions immediately.
     */
    public static function deactivate(User $user): void
    {
        $user->forceFill(['deactivated_at' => now(), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Audit::log('user.deactivated', $user, ['via' => 'admin']);
    }

    /**
     * @return Builder<User>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<User> $query */
        $query = parent::getEloquentQuery();

        return $query->with('organisation');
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
