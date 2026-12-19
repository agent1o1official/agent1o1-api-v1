<?php

declare(strict_types=1);

namespace App\Services\Admin\System;

use App\Enums\Admin\BackupStatus;
use App\Exceptions\Admin\AdminRefused;
use App\Jobs\Admin\RunBackupJob;
use App\Models\Admin\Backup;
use App\Models\Admin\SuperAdmin;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Make database backups and keep their records: pg_dump on PostgreSQL, a copy of the file on SQLite, gzipped, and encrypted when a password is set, onto the backup disk.
 *
 * One run at a time; there is deliberately no way to delete a backup here.
 */
final readonly class Backups
{
    private const int KEY_ROUNDS = 600000;

    public function __construct(private AdminAudit $audit) {}

    /**
     * Record a backup and run it now, as the scheduled command does; refused while another is running.
     *
     * @throws AdminRefused
     */
    public function run(?SuperAdmin $actor = null): Backup
    {
        return $this->perform($this->open($actor));
    }

    /**
     * Record a backup and run it on the queue, so a large database doesn't time out the request; refused while another is running.
     *
     * @throws AdminRefused
     */
    public function queue(SuperAdmin $actor): Backup
    {
        $backup = $this->open($actor);
        dispatch(new RunBackupJob($backup->id));

        return $backup->refresh();
    }

    /** Dump, compress, encrypt and store a recorded backup, marking how it went. */
    public function perform(Backup $backup): Backup
    {
        if ($backup->status === BackupStatus::Pending) {
            $backup->update(['status' => BackupStatus::Running, 'started_at' => now()]);
        }

        $path = trim(config()->string('backups.directory'), '/').'/'.now()->format('Y-m-d-His').'-'.$backup->id.'.sql.gz'.($this->password() === null ? '' : '.enc');

        try {
            $dump = gzencode($this->dump(), 6);

            if ($dump === false) {
                throw new RuntimeException('The dump could not be compressed.');
            }

            $dump = $this->encrypt($dump);

            if (! Storage::disk($backup->disk)->put($path, $dump)) {
                throw new RuntimeException('The backup could not be saved.');
            }

            $backup->update(['status' => BackupStatus::Completed, 'path' => $path, 'size_bytes' => strlen($dump), 'finished_at' => now()]);
        } catch (Throwable $e) {
            report($e);
            $backup->update(['status' => BackupStatus::Failed, 'error' => Str::limit($e->getMessage(), 2000, ''), 'finished_at' => now()]);
        }

        return $backup;
    }

    /**
     * Record a pending backup, unless one is already under way.
     *
     * @throws AdminRefused
     */
    private function open(?SuperAdmin $actor): Backup
    {
        $this->failStale();

        if (Backup::query()->whereIn('status', [BackupStatus::Pending, BackupStatus::Running])->exists()) {
            throw new AdminRefused('A backup is already running.', 409);
        }

        $backup = Backup::query()->create(['status' => BackupStatus::Pending, 'disk' => config()->string('backups.disk'), 'triggered_by' => $actor?->id]);

        if ($actor instanceof SuperAdmin) {
            $this->audit->record($actor, 'backups.started', $backup);
        }

        return $backup;
    }

    /**
     * Get a short-lived link to download a backup.
     *
     * @throws AdminRefused
     */
    public function downloadUrl(SuperAdmin $actor, Backup $backup, string $reason): string
    {
        $disk = Storage::disk($backup->disk);

        if ($backup->status !== BackupStatus::Completed || $backup->path === null) {
            throw new AdminRefused('This backup has no file to download.', 409);
        }

        if (! $disk->providesTemporaryUrls()) {
            throw new AdminRefused("The {$backup->disk} disk cannot make download links.", 409);
        }

        $this->audit->record($actor, 'backups.download_link', $backup, reason: $reason);

        return $disk->temporaryUrl($backup->path, now()->addMinutes(config()->integer('backups.download_url_ttl_minutes')));
    }

    /** Fail runs whose process died, so they stop blocking new ones. */
    public function failStale(): int
    {
        return Backup::query()->whereIn('status', [BackupStatus::Pending, BackupStatus::Running])->where('created_at', '<', now()->subMinutes(config()->integer('backups.stale_after_minutes')))
            ->update(['status' => BackupStatus::Failed, 'error' => 'The backup did not finish: its process stopped or timed out.', 'finished_at' => now()]);
    }

    /** Get the password backups are encrypted with, or null for none. */
    private function password(): ?string
    {
        $password = config('backups.password');

        return is_string($password) && $password !== '' ? $password : null;
    }

    /**
     * Encrypt a dump the way `openssl enc -aes-256-cbc -pbkdf2 -iter 600000` does, so opening it needs nothing from this app.
     *
     * @throws RuntimeException
     */
    private function encrypt(string $dump): string
    {
        $password = $this->password();

        if ($password === null) {
            return $dump;
        }

        $salt = random_bytes(8);
        $derived = hash_pbkdf2('sha256', $password, $salt, self::KEY_ROUNDS, 48, true);
        $encrypted = openssl_encrypt($dump, 'aes-256-cbc', substr($derived, 0, 32), OPENSSL_RAW_DATA, substr($derived, 32));

        if ($encrypted === false) {
            throw new RuntimeException('The dump could not be encrypted.');
        }

        return "Salted__{$salt}{$encrypted}";
    }

    /**
     * Dump the database.
     *
     * @throws RuntimeException
     */
    private function dump(): string
    {
        $connection = DB::connection();
        $config = Cast::array($connection->getConfig());

        if ($connection->getDriverName() === 'sqlite') {
            $database = Cast::string($config['database'] ?? '');

            if ($database === ':memory:' || ! is_file($database)) {
                throw new RuntimeException('An in-memory SQLite database cannot be backed up.');
            }

            return (string) file_get_contents($database);
        }

        if ($connection->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Backups support PostgreSQL and SQLite.');
        }

        $result = Process::timeout(config()->integer('backups.timeout_seconds'))
            ->env(['PGPASSWORD' => Cast::string($config['password'] ?? '')])
            ->run(['pg_dump', '--no-owner', '--no-privileges', '-h', Cast::string($config['host'] ?? '127.0.0.1'), '-p', Cast::string($config['port'] ?? '5432'), '-U', Cast::string($config['username'] ?? ''), Cast::string($config['database'] ?? '')]);

        if (! $result->successful()) {
            throw new RuntimeException('pg_dump failed: '.Str::limit($result->errorOutput(), 500, ''));
        }

        return $result->output();
    }
}
