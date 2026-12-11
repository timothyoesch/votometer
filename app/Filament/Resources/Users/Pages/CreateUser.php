<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\Audit;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Admins never set or see passwords: the new user receives a link to set
 * their own password.
 */
class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'password' => Str::password(40)];
    }

    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->record;
        $user->forceFill([
            'email_verified_at' => now(),
            'is_super_admin' => (bool) ($this->data['is_super_admin'] ?? false),
        ])->save();

        Audit::log('user.created', $user, ['via' => 'admin', 'super_admin' => $user->is_super_admin]);

        Password::sendResetLink(['email' => $user->email]);
    }
}
