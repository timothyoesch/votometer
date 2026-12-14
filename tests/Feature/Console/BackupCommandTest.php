<?php

use App\Console\Commands\BackupCommand;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    $this->backups = sys_get_temp_dir().'/votometer-backup-test-'.bin2hex(random_bytes(4));
    config([
        'votometer.backup.path' => $this->backups,
        'votometer.backup.passphrase' => 'eine-lange-passphrase',
        'votometer.backup.keep_days' => 14,
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->backups);
});

it('dumps the database, packs the files and encrypts the archive', function () {
    Process::fake();

    $this->artisan('votometer:backup')->assertSuccessful();

    Process::assertRanTimes(fn (PendingProcess $p) => $p->command[0] === 'pg_dump'
        && in_array('--format=custom', $p->command, true)
        && $p->environment['PGPASSWORD'] === config('database.connections.pgsql.password'), 1);
    Process::assertRan(fn (PendingProcess $p) => $p->command[0] === 'tar'
        && in_array('--directory='.storage_path(), $p->command, true)
        && in_array('app', $p->command, true));
    Process::assertRan(fn (PendingProcess $p) => $p->command[0] === 'gpg'
        && in_array('--symmetric', $p->command, true)
        && in_array('--cipher-algo=AES256', $p->command, true)
        && collect($p->command)->contains(fn (string $arg) => str_starts_with($arg, '--output='.$this->backups.'/'.BackupCommand::PREFIX)));

    // The passphrase never shows up on the command line, and the work folder is gone.
    Process::assertDidntRun(fn (PendingProcess $p) => collect($p->command)->contains(fn (string $arg) => str_contains($arg, 'eine-lange-passphrase')));
    expect(File::glob($this->backups.'/.work-*'))->toBe([]);
});

it('refuses to run without a passphrase', function () {
    Process::fake();
    config(['votometer.backup.passphrase' => null]);

    $this->artisan('votometer:backup')->assertFailed();

    Process::assertNothingRan();
});

it('fails and cleans up when pg_dump fails', function () {
    Process::fake(fn (PendingProcess $p) => $p->command[0] === 'pg_dump'
        ? Process::result(errorOutput: 'connection refused', exitCode: 1)
        : Process::result());

    $this->artisan('votometer:backup')->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $p) => $p->command[0] === 'gpg');
    expect(File::glob($this->backups.'/*'))->toBe([]);
});

it('deletes old backups but always keeps the newest one', function () {
    Process::fake();
    File::ensureDirectoryExists($this->backups);

    $old = $this->backups.'/'.BackupCommand::PREFIX.'2026-01-01_013000'.BackupCommand::SUFFIX;
    $recent = $this->backups.'/'.BackupCommand::PREFIX.'2026-12-10_013000'.BackupCommand::SUFFIX;
    $other = $this->backups.'/notes.txt';
    foreach ([$old, $recent, $other] as $file) {
        File::put($file, 'x');
    }
    touch($old, now()->subDays(30)->getTimestamp());
    touch($other, now()->subDays(30)->getTimestamp());
    touch($recent, now()->subDays(2)->getTimestamp());

    $this->artisan('votometer:backup')->assertSuccessful();

    expect(is_file($old))->toBeFalse()
        ->and(is_file($recent))->toBeTrue()
        ->and(is_file($other))->toBeTrue();
});

it('keeps the newest backup even if it is old', function () {
    config(['votometer.backup.passphrase' => null]);
    File::ensureDirectoryExists($this->backups);
    $only = $this->backups.'/'.BackupCommand::PREFIX.'2026-01-01_013000'.BackupCommand::SUFFIX;
    File::put($only, 'x');
    touch($only, now()->subDays(60)->getTimestamp());

    // A failed run never prunes.
    $this->artisan('votometer:backup')->assertFailed();

    expect(is_file($only))->toBeTrue();
});
