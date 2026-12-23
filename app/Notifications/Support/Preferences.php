<?php

namespace App\Notifications\Support;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Reading and saving the notification preferences of one user, for the
 * settings page and the signed page from the e-mails (D-107).
 */
final class Preferences
{
    /**
     * @return list<array{id: string, name: string, preferences: array<string, bool>}>
     */
    public static function forUser(User $user): array
    {
        return array_values($user->workspaces()->active()->orderBy('name')->get()
            ->map(fn (Workspace $workspace) => [
                'id' => $workspace->id,
                'name' => $workspace->name,
                'preferences' => collect(NotificationPreference::FIELDS)
                    ->mapWithKeys(fn (string $field) => [$field => (bool) NotificationPreference::for($user, $workspace->id)->{$field}])
                    ->all(),
            ])->all());
    }

    public static function save(Request $request, User $user): void
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'uuid', Rule::in($user->workspaces()->pluck('workspaces.id')->all())],
            ...collect(NotificationPreference::FIELDS)->mapWithKeys(fn (string $field) => [$field => ['required', 'boolean']])->all(),
        ]);

        $preference = NotificationPreference::for($user, $data['workspace_id']);
        $preference->fill(collect($data)->only(NotificationPreference::FIELDS)->all())->save();
    }
}
