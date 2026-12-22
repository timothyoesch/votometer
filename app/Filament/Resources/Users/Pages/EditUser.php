<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Support\Audit;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UserResource::sendPasswordResetAction(),
            UserResource::copyActivationLinkAction(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): User
    {
        /** @var User $record */
        $wasSuperAdmin = $record->is_super_admin;

        $record->fill(collect($data)->except('is_super_admin')->all());

        // Own admin rights can't be changed here (the toggle is disabled too).
        if (array_key_exists('is_super_admin', $data) && ! $record->is(auth()->user())) {
            $record->is_super_admin = (bool) $data['is_super_admin'];
        }

        $record->save();

        if ($wasSuperAdmin !== $record->is_super_admin) {
            Audit::log($record->is_super_admin ? 'user.super_admin_granted' : 'user.super_admin_revoked', $record, ['via' => 'admin']);
        }

        return $record;
    }
}
