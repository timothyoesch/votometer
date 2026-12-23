<?php

namespace App\Console\Commands;

use App\Actions\Workspaces\CreateWorkspace;
use App\Agreements\Agreement;
use App\Enums\WorkspaceRole;
use App\Models\AgreementAcceptance;
use App\Models\Circle;
use App\Models\Parliament\Committee;
use App\Models\User;
use App\Models\Workspace;
use App\Workspaces\WorkspaceDeletion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Fortify;
use ParagonIE\ConstantTime\Base32;
use PragmaRX\Google2FA\Google2FA;

/**
 * A known starting point for testing by hand (D-112): a fresh workspace
 * «Testumgebung» with one user per role, all with the password «votometer».
 * Running it again throws away everything the test users created and starts
 * over. The 2FA secrets come from the e-mail address, so an authenticator app
 * set up once keeps working; `--codes` prints the current codes instead.
 * Never in production.
 */
class TestbedCommand extends Command
{
    public const string PASSWORD = 'votometer';

    public const string DOMAIN = 'votometer.test';

    public const string WORKSPACE = 'Testumgebung';

    /** Kreis «Staatspolitik» gets these Kommissionen, if they are synced. */
    private const array COMMITTEES = ['SPK-N', 'SPK-S'];

    /**
     * name, role in the workspace (null: none), 2FA, Kommissions-Vereinbarung, in the Kreis, super admin.
     *
     * @var array<string, array{0: string, 1: WorkspaceRole|null, 2: bool, 3: bool, 4: bool, 5: bool}>
     */
    private const array USERS = [
        'anna' => ['Anna Inhaberin', WorkspaceRole::Owner, true, false, false, false],
        'otto' => ['Otto Mitinhaber', WorkspaceRole::Owner, true, false, false, false],
        'kim' => ['Kim Kommission', WorkspaceRole::Editor, true, true, true, false],
        'eva' => ['Eva Bearbeiterin', WorkspaceRole::Editor, false, false, false, false],
        'lea' => ['Lea Leserin', WorkspaceRole::Viewer, false, false, false, false],
        'admin' => ['Sam Superadmin', null, true, false, false, true],
    ];

    /**
     * @var string
     */
    protected $signature = 'votometer:testbed
        {--codes : Nur die aktuellen Zwei-Faktor-Codes anzeigen}
        {--force : Ohne Rückfrage zurücksetzen}';

    /**
     * @var string
     */
    protected $description = 'Testumgebung mit einer Person pro Rolle neu aufsetzen (nicht in Produktion)';

    public function handle(CreateWorkspace $create, WorkspaceDeletion $deletion): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Nicht in Produktion.');

            return self::FAILURE;
        }

        if ($this->option('codes')) {
            $this->codes();

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Alles, was die Test-Personen angelegt haben, wird gelöscht. Weiter?', true)) {
            return self::FAILURE;
        }

        $emails = array_map(self::email(...), array_keys(self::USERS));

        // Every workspace a test user created or belongs to, with its files.
        $old = Workspace::query()
            ->whereIn('created_by', User::query()->whereIn('email', $emails)->select('id'))
            ->orWhereHas('members', fn ($q) => $q->whereIn('email', $emails))
            ->get();
        foreach ($old as $workspace) {
            $deletion->purge($workspace);
        }

        /** @var array<string, User> $users */
        $users = [];
        foreach (self::USERS as $key => [$name, , $twoFactor, $committee, , $admin]) {
            $users[$key] = $this->user($key, $name, $twoFactor, $committee, $admin);
        }

        $workspace = $create->handle($users['anna'], self::WORKSPACE);
        $workspace->update(['committee_work' => true]);
        foreach (self::USERS as $key => [, $role]) {
            if ($role !== null && $key !== 'anna') {
                $workspace->addMember($users[$key], $role);
            }
        }
        User::query()->whereIn('email', $emails)->update(['current_workspace_id' => $workspace->id]);

        $committees = Committee::query()->whereIn('abbreviation', self::COMMITTEES)->pluck('id');
        $circle = new Circle(['name' => 'Staatspolitik', 'created_by' => $users['anna']->id]);
        $circle->workspace_id = $workspace->id;
        $circle->save();
        $circle->committees()->sync($committees->all());
        foreach (self::USERS as $key => $row) {
            if ($row[4]) {
                $circle->members()->attach($users[$key]->id);
            }
        }

        $this->info("Arbeitsbereich «{$workspace->name}»: ".route('workspaces.show', $workspace));
        if ($committees->count() < count(self::COMMITTEES)) {
            $this->warn('Kommissionen '.implode(', ', self::COMMITTEES).' fehlen (zuerst die Ratsmitglieder synchronisieren); der Kreis hat '.$committees->count().'.');
        }
        $this->line('Passwort für alle: '.self::PASSWORD);
        $this->table(
            ['E-Mail', 'Name', 'Rolle', '2FA-Schlüssel', 'Wiederherstellungscode', 'Kommission'],
            array_map(fn (string $key) => [
                self::email($key),
                self::USERS[$key][0],
                self::USERS[$key][5] ? 'Superadmin' : self::USERS[$key][1]->label(),
                self::USERS[$key][2] ? self::totpSecret($key) : '–',
                self::USERS[$key][2] ? self::recoveryCode($key) : '–',
                self::USERS[$key][4] ? 'Kreis Staatspolitik, Vereinbarung angenommen' : '–',
            ], array_keys(self::USERS)),
        );
        $this->line('Die 2FA-Schlüssel bleiben bei jedem Lauf gleich. Aktuelle Codes: php artisan votometer:testbed --codes');

        return self::SUCCESS;
    }

    private function user(string $key, string $name, bool $twoFactor, bool $committee, bool $admin): User
    {
        $user = User::query()->firstOrNew(['email' => self::email($key)]);
        $user->forceFill([
            'name' => $name,
            'password' => Hash::make(self::PASSWORD),
            'email_verified_at' => now(),
            'activated_at' => now(),
            'deactivated_at' => null,
            'is_super_admin' => $admin,
            'current_workspace_id' => null,
            'two_factor_secret' => $twoFactor ? Fortify::currentEncrypter()->encrypt(self::totpSecret($key)) : null,
            'two_factor_recovery_codes' => $twoFactor ? Fortify::currentEncrypter()->encrypt((string) json_encode([self::recoveryCode($key)])) : null,
            'two_factor_confirmed_at' => $twoFactor ? now() : null,
        ])->save();

        // Signed out everywhere, nothing left from earlier runs.
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('notification_preferences')->where('user_id', $user->id)->delete();
        AgreementAcceptance::query()->where('user_id', $user->id)->delete();
        AgreementAcceptance::query()->create(['user_id' => $user->id, 'agreement' => Agreement::Terms, 'version' => Agreement::Terms->version(), 'accepted_at' => now()]);
        if ($committee) {
            AgreementAcceptance::query()->create(['user_id' => $user->id, 'agreement' => Agreement::Committee, 'version' => Agreement::Committee->version(), 'accepted_at' => now()]);
        }

        return $user;
    }

    private function codes(): void
    {
        $google = new Google2FA;
        $rows = [];
        foreach (self::USERS as $key => $row) {
            if ($row[2]) {
                $rows[] = [self::email($key), $google->getCurrentOtp(self::totpSecret($key))];
            }
        }
        $this->table(['E-Mail', 'Code (30 s gültig)'], $rows);
    }

    public static function email(string $key): string
    {
        return $key.'@'.self::DOMAIN;
    }

    /** The same base32 secret on every run: an authenticator app keeps working. */
    public static function totpSecret(string $key): string
    {
        return substr(Base32::encodeUpperUnpadded(hash('sha256', 'votometer-testbed-'.$key, true)), 0, 32);
    }

    public static function recoveryCode(string $key): string
    {
        return "testbed-{$key}-recovery";
    }
}
