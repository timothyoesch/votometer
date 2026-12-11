<?php

namespace App\Console\Commands;

use App\Enums\OrganisationKind;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a user without putting credentials into .env (docs/decisions.md D-024).
 * The password is only ever asked for interactively and hidden, so it never
 * ends up in shell history; or the user sets it via an e-mailed link.
 */
class CreateUserCommand extends Command
{
    protected $signature = 'votometer:user:create
        {--name= : Vor- und Nachname}
        {--email= : E-Mail-Adresse}
        {--organisation= : Name der Organisation (wird angelegt, falls sie fehlt)}
        {--super-admin : Zugriff auf die Administration (/admin) gewähren}
        {--send-reset-link : Kein Passwort abfragen, sondern einen Link zum Setzen des Passworts senden}';

    protected $description = 'Benutzerkonto anlegen (z. B. die erste Administratorin bei der Installation)';

    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask(__('commands.user.name'))));
        $email = Str::lower(trim((string) ($this->option('email') ?: $this->ask(__('commands.user.email')))));

        $validator = Validator::make(['name' => $name, 'email' => $email], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $sendResetLink = (bool) $this->option('send-reset-link');

        if ($sendResetLink) {
            $password = Str::password(40);
        } else {
            if (! $this->input->isInteractive()) {
                $this->components->error(__('commands.user.password_interactive_only'));

                return self::FAILURE;
            }

            $password = $this->askForPassword();

            if ($password === null) {
                return self::FAILURE;
            }
        }

        $organisation = null;
        $organisationName = trim((string) $this->option('organisation'));

        if ($organisationName !== '') {
            $organisation = Organisation::query()->firstOrCreate(
                ['name' => $organisationName],
                ['kind' => OrganisationKind::Other],
            );
        }

        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'organisation_id' => $organisation?->id,
        ]);
        $user->email_verified_at = now();
        $user->is_super_admin = (bool) $this->option('super-admin');
        $user->save();

        Audit::log('user.created', $user, ['via' => 'cli', 'super_admin' => $user->is_super_admin]);

        $this->components->info(__('commands.user.created', ['email' => $email]));

        if ($user->is_super_admin) {
            $this->components->warn(__('commands.user.two_factor_hint'));
        }

        if ($sendResetLink) {
            $status = PasswordBroker::sendResetLink(['email' => $email]);
            $this->components->info(__($status));
        }

        return self::SUCCESS;
    }

    private function askForPassword(): ?string
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $password = (string) $this->secret(__('commands.user.password'));
            $confirmation = (string) $this->secret(__('commands.user.password_confirmation'));

            $validator = Validator::make(
                ['password' => $password, 'password_confirmation' => $confirmation],
                ['password' => ['required', 'string', Password::default(), 'confirmed']],
            );

            if (! $validator->fails()) {
                return $password;
            }

            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }
        }

        return null;
    }
}
