<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;

/**
 * Copies the SQLite database to storage/app/backups and deletes copies older than the retention.
 *
 * VACUUM INTO writes a consistent snapshot even while the site keeps using the database.
 */
#[Signature('app:backup-database {--keep=14 : Days of backups to keep}')]
#[Description('Back up the SQLite database and delete old backups')]
class BackupDatabase extends Command
{
    private const string FILENAME_FORMAT = 'Y-m-d-His';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->error('Only SQLite databases can be backed up with this command.');

            return self::FAILURE;
        }

        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);

        $backup = $directory.'/moodler-'.Carbon::now()->format(self::FILENAME_FORMAT).'.sqlite';
        DB::statement('vacuum into ?', [$backup]);

        if (! $this->isIntact($backup)) {
            File::delete($backup);
            $this->error('The backup failed its integrity check and was deleted.');

            return self::FAILURE;
        }

        $deleted = $this->deleteBackupsOlderThan(Carbon::now()->subDays((int) $this->option('keep')), $directory);

        $this->info('Backed up the database to '.basename($backup).", deleted {$deleted} old backup(s).");

        return self::SUCCESS;
    }

    private function isIntact(string $backup): bool
    {
        $copy = new PDO('sqlite:'.$backup);

        return $copy->query('pragma integrity_check')->fetchColumn() === 'ok';
    }

    private function deleteBackupsOlderThan(Carbon $cutoff, string $directory): int
    {
        $deleted = 0;

        foreach (File::glob($directory.'/moodler-*.sqlite') as $backup) {
            $takenAt = Carbon::createFromFormat(self::FILENAME_FORMAT, substr(basename($backup), 8, -7));

            if ($takenAt instanceof Carbon && $takenAt->lt($cutoff)) {
                File::delete($backup);
                $deleted++;
            }
        }

        return $deleted;
    }
}
