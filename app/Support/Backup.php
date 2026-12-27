<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use PharData;
use RuntimeException;

/**
 * Backups of the garage's data: the database as a compressed SQL file,
 * and the uploaded files (photos, receipts, the logo) as an archive.
 * Both are written to storage/app/backups and old ones are cleared out.
 */
class Backup
{
    /**
     * Tables backed up empty: short-lived data that is useless after a
     * restore and dangerous in the wrong hands.
     */
    private const WITHOUT_ROWS = ['sessions', 'cache', 'cache_locks', 'portal_tokens', 'jobs', 'job_batches', 'failed_jobs'];

    private const NAME = '/^garage-\d{4}-\d{2}-\d{2}-\d{6}-(database\.sql\.gz|files\.tar\.gz)$/';

    public static function directory(): string
    {
        return config('garage.backup_path') ?? storage_path('app/backups');
    }

    /**
     * Make a backup now and return the names of the files written.
     *
     * @return list<string>
     */
    public static function run(): array
    {
        File::ensureDirectoryExists(self::directory());

        $stamp = now()->format('Y-m-d-His');
        $written = [self::dumpDatabase("garage-{$stamp}-database.sql.gz")];

        if ($files = self::archiveUploads("garage-{$stamp}-files.tar.gz")) {
            $written[] = $files;
        }

        self::prune();

        return $written;
    }

    /**
     * Backups on disk, newest first.
     *
     * @return Collection<int, array{name: string, size: int, made: int, kind: string}>
     */
    public static function all(): Collection
    {
        if (! File::isDirectory(self::directory())) {
            return collect();
        }

        return collect(File::files(self::directory()))
            ->filter(fn ($file) => preg_match(self::NAME, $file->getFilename()))
            ->map(fn ($file) => [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'made' => $file->getMTime(),
                'kind' => str_contains($file->getFilename(), 'database') ? 'Database' : 'Uploaded files',
            ])
            ->sortByDesc('name')
            ->values();
    }

    /**
     * The full path of a backup, or null when the name is not one of ours.
     */
    public static function path(string $name): ?string
    {
        $path = self::directory().DIRECTORY_SEPARATOR.$name;

        return preg_match(self::NAME, $name) && File::isFile($path) ? $path : null;
    }

    /**
     * Remove backups older than the number of days kept.
     */
    public static function prune(): int
    {
        $cutoff = now()->subDays((int) config('garage.backup_keep_days'))->getTimestamp();

        return self::all()
            ->filter(fn (array $backup) => $backup['made'] < $cutoff)
            ->each(fn (array $backup) => File::delete(self::path($backup['name'])))
            ->count();
    }

    /**
     * Write every table as SQL that recreates and refills it. Done in PHP
     * so it needs no database client program on the server.
     */
    private static function dumpDatabase(string $name): string
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $mysql = $connection->getDriverName() !== 'sqlite';
        $out = gzopen(self::directory().DIRECTORY_SEPARATOR.$name, 'wb9');

        if ($out === false) {
            throw new RuntimeException('The backup file could not be written. Check that storage/app/backups is writable.');
        }

        gzwrite($out, '-- '.config('garage.name').' backup, '.now()->toDateTimeString()."\n");
        gzwrite($out, $mysql ? "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n" : "PRAGMA foreign_keys=OFF;\n\n");

        foreach (self::tables($mysql) as $table => $create) {
            $quoted = $mysql ? "`{$table}`" : "\"{$table}\"";

            gzwrite($out, "DROP TABLE IF EXISTS {$quoted};\n{$create};\n\n");

            // Sign-in sessions and one-time tokens would let whoever holds the file in.
            if (in_array($table, self::WITHOUT_ROWS, true)) {
                continue;
            }

            $rows = $pdo->query("SELECT * FROM {$quoted}", PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                $values = array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), $row);

                gzwrite($out, "INSERT INTO {$quoted} VALUES (".implode(', ', $values).");\n");
            }

            gzwrite($out, "\n");
        }

        gzwrite($out, $mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n");
        gzclose($out);

        return $name;
    }

    /**
     * @return array<string, string> table name => the statement that creates it
     */
    private static function tables(bool $mysql): array
    {
        if (! $mysql) {
            return collect(DB::select("select name, sql from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"))
                ->mapWithKeys(fn ($table) => [$table->name => $table->sql])
                ->all();
        }

        $tables = [];

        foreach (DB::select("show full tables where Table_type = 'BASE TABLE'") as $row) {
            $table = array_values((array) $row)[0];
            $tables[$table] = array_values((array) DB::selectOne("show create table `{$table}`"))[1];
        }

        return $tables;
    }

    /**
     * Archive everything staff and customers have uploaded. Returns null
     * when there is nothing to archive yet.
     */
    private static function archiveUploads(string $name): ?string
    {
        $uploads = storage_path('app/private');

        if (! File::isDirectory($uploads) || File::allFiles($uploads) === []) {
            return null;
        }

        $tar = self::directory().DIRECTORY_SEPARATOR.substr($name, 0, -3);

        $archive = new PharData($tar);
        $archive->buildFromDirectory($uploads);
        $archive->compress(\Phar::GZ);

        unset($archive);
        File::delete($tar);

        return $name;
    }

    /**
     * 1536 reads as "1.5 KB".
     */
    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1_048_576 => round($bytes / 1_048_576, 1).' MB',
            $bytes >= 1024 => round($bytes / 1024, 1).' KB',
            default => $bytes.' bytes',
        };
    }
}
