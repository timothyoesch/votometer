<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Number;
use Throwable;

/**
 * Nightly backup (PLAN.md §8): pg_dump of the database plus storage/app
 * (documents, portraits), packed into one tar.gz and encrypted with GnuPG
 * (AES-256, passphrase from BACKUP_PASSPHRASE). Old backups are deleted after
 * BACKUP_KEEP_DAYS, but the newest one is always kept. Restore: docs/deploy.md.
 */
class BackupCommand extends Command
{
    public const string PREFIX = 'votometer-';

    public const string SUFFIX = '.tar.gz.gpg';

    protected $signature = 'votometer:backup';

    protected $description = 'Datenbank und Dateien verschlüsselt sichern';

    public function handle(): int
    {
        /** @var array{path: string, passphrase: string|null, keep_days: int} $config */
        $config = config('votometer.backup');

        if (blank($config['passphrase'])) {
            $this->error('BACKUP_PASSPHRASE ist nicht gesetzt. Ohne Passphrase wird keine Sicherung erstellt.');
            Log::error('Backup skipped: BACKUP_PASSPHRASE is not set.');

            return self::FAILURE;
        }

        File::ensureDirectoryExists($config['path'], 0700);

        $target = $config['path'].'/'.self::PREFIX.now()->format('Y-m-d_His').self::SUFFIX;
        $work = $config['path'].'/.work-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($work.'/gnupg', 0700);

        try {
            $this->dumpDatabase($work.'/database.dump');
            $this->pack($work.'/database.dump', $work.'/backup.tar.gz');
            $this->encrypt($work, $work.'/backup.tar.gz', $target, (string) $config['passphrase']);
        } catch (Throwable $e) {
            File::delete($target);
            Log::error('Backup failed.', ['error' => $e->getMessage()]);
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            File::deleteDirectory($work);
        }

        $deleted = $this->prune($config['path'], $config['keep_days']);
        $size = is_file($target) ? Number::fileSize((int) filesize($target)) : '?';

        Log::info('Backup written.', ['file' => basename($target), 'size' => $size, 'pruned' => $deleted]);
        $this->info("Sicherung erstellt: {$target} ({$size}), {$deleted} alte gelöscht.");

        return self::SUCCESS;
    }

    private function dumpDatabase(string $file): void
    {
        /** @var array{host: string, port: int|string, database: string, username: string, password: string|null} $db */
        $db = config('database.connections.'.config('database.default'));

        Process::env(['PGPASSWORD' => (string) $db['password']])
            ->timeout(1800)
            ->run([
                'pg_dump',
                '--format=custom',
                '--no-owner',
                '--no-privileges',
                '--host='.$db['host'],
                '--port='.$db['port'],
                '--username='.$db['username'],
                '--file='.$file,
                $db['database'],
            ])
            ->throw();
    }

    private function pack(string $dump, string $archive): void
    {
        Process::timeout(1800)
            ->run([
                'tar', '--create', '--gzip', '--file='.$archive,
                '--directory='.dirname($dump), basename($dump),
                '--directory='.storage_path(), 'app',
            ])
            ->throw();
    }

    private function encrypt(string $work, string $archive, string $target, string $passphrase): void
    {
        $passphraseFile = $work.'/passphrase';
        File::put($passphraseFile, $passphrase);
        chmod($passphraseFile, 0600);

        Process::env(['GNUPGHOME' => $work.'/gnupg'])
            ->timeout(1800)
            ->run([
                'gpg', '--batch', '--yes', '--quiet',
                '--pinentry-mode=loopback',
                '--passphrase-file='.$passphraseFile,
                '--symmetric', '--cipher-algo=AES256',
                '--output='.$target,
                $archive,
            ])
            ->throw();

        // Only the app user may read the backups.
        if (is_file($target)) {
            chmod($target, 0600);
        }
    }

    /**
     * Deletes backups older than $keepDays, but never the newest one.
     */
    private function prune(string $path, int $keepDays): int
    {
        $files = collect(File::glob($path.'/'.self::PREFIX.'*'.self::SUFFIX))
            ->sortByDesc(fn (string $file) => filemtime($file))
            ->values();

        $cutoff = now()->subDays($keepDays)->getTimestamp();

        return $files->slice(1)
            ->filter(fn (string $file) => filemtime($file) < $cutoff)
            ->each(fn (string $file) => File::delete($file))
            ->count();
    }
}
