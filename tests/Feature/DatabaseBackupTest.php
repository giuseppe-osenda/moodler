<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    private string $workDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDirectory = sys_get_temp_dir().'/moodler-backup-test-'.uniqid();
        File::ensureDirectoryExists($this->workDirectory.'/storage');
        $this->app->useStoragePath($this->workDirectory.'/storage');

        $database = $this->workDirectory.'/database.sqlite';
        touch($database);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');

        DB::statement('create table playlists (id integer primary key, name text)');
        DB::table('playlists')->insert(['name' => 'Rainy Sunday']);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite');
        File::deleteDirectory($this->workDirectory);

        parent::tearDown();
    }

    public function test_it_writes_a_dated_copy_of_the_database_with_its_data(): void
    {
        Carbon::setTestNow('2026-12-01 03:00:00');

        $this->artisan('app:backup-database')->assertSuccessful();

        $backup = storage_path('app/backups/moodler-2026-12-01-030000.sqlite');
        $this->assertFileExists($backup);

        $copy = new PDO('sqlite:'.$backup);
        $this->assertSame('Rainy Sunday', $copy->query('select name from playlists')->fetchColumn());
    }

    public function test_it_deletes_backups_older_than_the_retention_and_keeps_the_rest(): void
    {
        Carbon::setTestNow('2026-12-15 03:00:00');
        $backups = storage_path('app/backups');
        File::ensureDirectoryExists($backups);
        File::put("{$backups}/moodler-2026-11-30-030000.sqlite", 'old');
        File::put("{$backups}/moodler-2026-12-02-030000.sqlite", 'recent');
        File::put("{$backups}/notes.txt", 'not a backup');

        $this->artisan('app:backup-database')->assertSuccessful();

        $this->assertFileDoesNotExist("{$backups}/moodler-2026-11-30-030000.sqlite");
        $this->assertFileExists("{$backups}/moodler-2026-12-02-030000.sqlite");
        $this->assertFileExists("{$backups}/notes.txt");
        $this->assertFileExists("{$backups}/moodler-2026-12-15-030000.sqlite");
    }

    public function test_it_runs_every_night(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command ?? '', 'app:backup-database'));

        $this->assertNotNull($event);
        $this->assertSame('0 3 * * *', $event->expression);
    }
}
