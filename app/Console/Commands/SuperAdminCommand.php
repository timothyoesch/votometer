<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SuperAdminCommand extends Command
{
    protected $signature = 'votometer:user:super-admin
        {email : E-Mail-Adresse des Kontos}
        {--revoke : Rechte entziehen statt gewähren}';

    protected $description = 'Administrationsrechte (/admin) gewähren oder entziehen';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user === null) {
            $this->components->error(__('commands.user.not_found', ['email' => $email]));

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');
        $user->is_super_admin = $grant;
        $user->save();

        Audit::log($grant ? 'user.super_admin_granted' : 'user.super_admin_revoked', $user, ['via' => 'cli']);

        $this->components->info(__($grant ? 'commands.user.super_admin_granted' : 'commands.user.super_admin_revoked', ['email' => $email]));

        if ($grant) {
            $this->components->warn(__('commands.user.two_factor_hint'));
        }

        if (! $grant && ! User::query()->where('is_super_admin', true)->exists()) {
            $this->components->warn(__('commands.user.no_super_admin_left'));
        }

        return self::SUCCESS;
    }
}
