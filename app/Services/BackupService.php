<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\Setting;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Phase 7 backups — database + uploaded files in one private zip.
 *
 * A backup zip (storage/app/private/backups/backup-*.zip) contains:
 *  - database.sqlite  (SQLite file copy) OR database.sql (SQL dump;
 *    MySQL uses mysqldump when available, else a PDO-generated dump)
 *  - files/public-uploads/…  (public/uploads — branding, photos)
 *  - files/private/…         (storage/app/private, excluding backups/)
 *  - manifest.json           (created_at, app name, driver, file counts)
 *
 * Restore is deliberately careful: the zip is validated (manifest +
 * database entry + path-traversal guard), extracted to a temp folder,
 * a pre-restore safety backup is taken first, and only then are the
 * database and files replaced. Retention keeps the newest N backups
 * (Settings: backup_retention_count, default 7).
 *
 * Paths/connection are injectable so tests can run a full round-trip
 * against a temporary file-based SQLite database and temp folders.
 */
class BackupService
{
    private string $backupDir;

    /** @var array<string,string> source dir => zip prefix */
    private array $fileDirs;

    public function __construct(
        ?string $backupDir = null,
        ?array $fileDirs = null,
        private ?string $dbPath = null,
        private ?string $connection = null,
        private ?int $retention = null,
    ) {
        $this->backupDir = $backupDir ?? storage_path('app/private/backups');
        $this->fileDirs = $fileDirs ?? [
            public_path('uploads') => 'files/public-uploads',
            storage_path('app/private') => 'files/private',
        ];
    }

    public function retentionCount(): int
    {
        return $this->retention ?? max(1, (int) Setting::get('backup_retention_count', 7));
    }

    public function backupDir(): string
    {
        return $this->backupDir;
    }

    /** Latest-first backup records whose files still exist. */
    public function list()
    {
        return Backup::with('creator')->latest('id')->get()
            ->filter(fn (Backup $b) => File::exists($this->absolutePath($b)));
    }

    /** Dashboard status: last backup time/size + totals. */
    public function status(): array
    {
        $backups = $this->list();
        $last = $backups->first();

        return [
            'last' => $last,
            'count' => $backups->count(),
            'total_bytes' => (int) $backups->sum('size_bytes'),
            'retention' => $this->retentionCount(),
        ];
    }

    public function absolutePath(Backup $backup): string
    {
        return $this->backupDir.DIRECTORY_SEPARATOR.$backup->filename;
    }

    /* ------------------------------------------------------------------ */
    /* Create                                                              */
    /* ------------------------------------------------------------------ */

    public function create(string $type = 'manual', ?User $user = null, ?int $protectBackupId = null): Backup
    {
        File::ensureDirectoryExists($this->backupDir);

        $filename = 'backup-'.now()->format('Ymd-His').'-'.strtolower(str()->random(4)).'.zip';
        $zipPath = $this->backupDir.DIRECTORY_SEPARATOR.$filename;

        $workDir = $this->backupDir.DIRECTORY_SEPARATOR.'.work-'.strtolower(str()->random(8));
        File::ensureDirectoryExists($workDir);

        try {
            [$dbFile, $driver] = $this->dumpDatabase($workDir);
            $fileCount = $this->countFiles();

            $manifest = [
                'created_at' => now()->toIso8601String(),
                'app_name' => (string) Setting::get('hospital_name', config('app.name')),
                'db_driver' => $driver,
                'db_file' => $dbFile,
                'file_count' => $fileCount,
                'type' => $type,
                'laravel_version' => app()->version(),
            ];
            File::put($workDir.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup zip file.');
            }
            $zip->addFile($workDir.DIRECTORY_SEPARATOR.$dbFile, $dbFile);
            $zip->addFile($workDir.DIRECTORY_SEPARATOR.'manifest.json', 'manifest.json');
            $this->addFilesToZip($zip);
            $zip->close();
        } finally {
            File::deleteDirectory($workDir);
        }

        $backup = Backup::create([
            'filename' => $filename,
            'path' => 'backups/'.$filename,
            'size_bytes' => File::size($zipPath),
            'type' => $type,
            'status' => 'completed',
            'db_driver' => $manifest['db_driver'],
            'file_count' => $manifest['file_count'],
            'manifest' => $manifest,
            'created_by' => $user?->id,
        ]);

        AuditLogger::log('backup.created', $backup, "Backup created ({$type}): {$filename} · ".$backup->sizeLabel()." · {$manifest['file_count']} file(s)");

        $this->enforceRetention($protectBackupId);

        return $backup;
    }

    /** Delete backups beyond the retention count (newest kept). */
    public function enforceRetention(?int $protectBackupId = null): void
    {
        $keep = $this->retentionCount();
        $backups = Backup::latest('id')->get();
        foreach ($backups->slice($keep) as $old) {
            if ($protectBackupId && $old->id === $protectBackupId) {
                continue;
            }
            File::delete($this->absolutePath($old));
            $old->delete();
        }
    }

    /* ------------------------------------------------------------------ */
    /* Restore                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Restore a backup. Takes a pre-restore safety backup first, then
     * replaces the database and uploaded files. Returns the safety backup.
     */
    public function restore(Backup $backup, ?User $user = null): Backup
    {
        $zipPath = $this->absolutePath($backup);
        if (! File::exists($zipPath)) {
            throw new RuntimeException('Backup file not found on disk.');
        }

        $extractDir = $this->backupDir.DIRECTORY_SEPARATOR.'.restore-'.strtolower(str()->random(8));
        File::ensureDirectoryExists($extractDir);

        try {
            $manifest = $this->extractValidated($zipPath, $extractDir);

            // Safety first: snapshot the current state before touching it.
            // The target backup is protected from retention pruning here.
            $safety = $this->create('pre_restore', $user, protectBackupId: $backup->id);

            $this->restoreDatabase($extractDir, $manifest);
            $this->restoreFiles($extractDir);

            AuditLogger::log('backup.restored', $backup, "Backup restored: {$backup->filename} (safety backup {$safety->filename} taken first)");

            return $safety;
        } finally {
            File::deleteDirectory($extractDir);
        }
    }

    /** Open + validate the zip, extract safely, return the manifest. */
    private function extractValidated(string $zipPath, string $extractDir): array
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Backup file is not a readable zip archive.');
        }

        $manifestJson = $zip->getFromName('manifest.json');
        if ($manifestJson === false) {
            $zip->close();
            throw new RuntimeException('Backup is invalid: manifest.json is missing.');
        }
        $manifest = json_decode($manifestJson, true);
        if (! is_array($manifest) || empty($manifest['db_file']) || empty($manifest['db_driver'])) {
            $zip->close();
            throw new RuntimeException('Backup is invalid: manifest is incomplete.');
        }
        if ($zip->locateName($manifest['db_file']) === false) {
            $zip->close();
            throw new RuntimeException('Backup is invalid: database entry is missing.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            $normalized = str_replace('\\', '/', (string) $name);
            if (str_starts_with($normalized, '/') || preg_match('#(^|/)\.\.(/|$)#', $normalized) || preg_match('#^[a-zA-Z]:/#', $normalized)) {
                $zip->close();
                throw new RuntimeException('Backup is invalid: unsafe file path inside the archive.');
            }
        }

        $zip->extractTo($extractDir);
        $zip->close();

        return $manifest;
    }

    private function restoreDatabase(string $extractDir, array $manifest): void
    {
        $source = $extractDir.DIRECTORY_SEPARATOR.$manifest['db_file'];
        if (! File::exists($source)) {
            throw new RuntimeException('Backup database entry could not be extracted.');
        }

        $driver = $this->driver();

        if ($manifest['db_file'] === 'database.sqlite') {
            if ($driver !== 'sqlite') {
                throw new RuntimeException('Backup was made on SQLite but this server uses '.$driver.' — restore on a matching database server.');
            }
            $target = $this->sqlitePath();
            if (! $target) {
                throw new RuntimeException('Cannot restore a SQLite file backup into an in-memory database.');
            }
            $isAppDb = $this->isAppDatabaseFile($target);
            if ($isAppDb) {
                DB::disconnect($this->connection);
            }
            File::ensureDirectoryExists(dirname($target));
            File::copy($source, $target);
            if ($isAppDb) {
                DB::reconnect($this->connection);
            }

            return;
        }

        // SQL dump restore.
        $sql = File::get($source);
        if ($driver === 'sqlite') {
            $target = $this->sqlitePath();
            if (! $target) {
                // In-memory app database: replay the dump on the live
                // connection (DROP + CREATE + INSERT statements).
                DB::connection($this->connection)->unprepared($sql);

                return;
            }
            $isAppDb = $this->isAppDatabaseFile($target);
            if ($isAppDb) {
                DB::disconnect($this->connection);
            }
            File::delete($target);
            $pdo = new \PDO('sqlite:'.$target);
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $pdo->exec($sql);
            $pdo = null;
            if ($isAppDb) {
                DB::reconnect($this->connection);
            }

            return;
        }

        DB::connection($this->connection)->unprepared('SET FOREIGN_KEY_CHECKS=0;');
        try {
            DB::connection($this->connection)->unprepared($sql);
        } finally {
            DB::connection($this->connection)->unprepared('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    private function restoreFiles(string $extractDir): void
    {
        foreach ($this->fileDirs as $targetDir => $prefix) {
            $sourceDir = $extractDir.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $prefix);
            if (! File::isDirectory($sourceDir)) {
                continue;
            }
            File::ensureDirectoryExists($targetDir);
            $this->clearDirectory($targetDir);
            File::copyDirectory($sourceDir, $targetDir);
        }
    }

    /** Empty a directory without deleting the backups folder inside it. */
    private function clearDirectory(string $dir): void
    {
        $backupReal = realpath($this->backupDir) ?: $this->backupDir;
        foreach (File::allFiles($dir, hidden: true) as $file) {
            $path = $file->getPathname();
            if (str_starts_with($path, $backupReal)) {
                continue;
            }
            File::delete($path);
        }
        foreach (File::directories($dir) as $sub) {
            if (str_starts_with($sub, $backupReal) || $sub === $backupReal) {
                continue;
            }
            File::deleteDirectory($sub);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Database dump                                                       */
    /* ------------------------------------------------------------------ */

    /** @return array{0:string,1:string} [db filename inside zip, driver] */
    private function dumpDatabase(string $workDir): array
    {
        $driver = $this->driver();

        if ($driver === 'sqlite') {
            $path = $this->sqlitePath();
            if ($path && File::exists($path)) {
                File::copy($path, $workDir.DIRECTORY_SEPARATOR.'database.sqlite');

                return ['database.sqlite', 'sqlite'];
            }
            // In-memory SQLite (tests without a file): dump via PDO.
            File::put($workDir.DIRECTORY_SEPARATOR.'database.sql', $this->sqliteSqlDump());

            return ['database.sql', 'sqlite'];
        }

        if ($driver === 'mysql') {
            $dump = $this->mysqlDump();
            File::put($workDir.DIRECTORY_SEPARATOR.'database.sql', $dump);

            return ['database.sql', 'mysql'];
        }

        throw new RuntimeException('Backups support SQLite and MySQL databases; this server uses '.$driver.'.');
    }

    private function driver(): string
    {
        return DB::connection($this->connection)->getDriverName();
    }

    private function sqlitePath(): ?string
    {
        if ($this->dbPath) {
            return $this->dbPath;
        }
        $database = (string) config('database.connections.'.($this->connection ?? config('database.default')).'.database');

        return ($database === '' || $database === ':memory:') ? null : $database;
    }

    /** True when $target is the live app connection's SQLite file. */
    private function isAppDatabaseFile(string $target): bool
    {
        $appDatabase = (string) config('database.connections.'.($this->connection ?? config('database.default')).'.database');
        if ($appDatabase === '' || $appDatabase === ':memory:') {
            return false;
        }
        $normalize = fn (string $p) => str_replace('\\', '/', $p);

        return $normalize($target) === $normalize($appDatabase);
    }

    private function sqliteSqlDump(): string
    {
        $pdo = DB::connection($this->connection)->getPdo();
        // No BEGIN/COMMIT: a restore may replay this dump inside an
        // existing transaction, where a nested BEGIN would fail.
        $sql = "-- Hospital HMS SQLite backup ".now()->toIso8601String()."\nPRAGMA foreign_keys=OFF;\n";
        $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($tables as $table) {
            $sql .= 'DROP TABLE IF EXISTS "'.$table['name'].'";'."\n".$table['sql'].";\n";
            $rows = $pdo->query('SELECT * FROM "'.$table['name'].'"')->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $cols = implode(',', array_map(fn ($c) => '"'.$c.'"', array_keys($row)));
                $vals = implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row)));
                $sql .= 'INSERT INTO "'.$table['name'].'" ('.$cols.') VALUES ('.$vals.');'."\n";
            }
        }
        $sql .= "PRAGMA foreign_keys=ON;\n";

        return $sql;
    }

    private function mysqlDump(): string
    {
        $config = config('database.connections.'.($this->connection ?? config('database.default')));

        // Prefer mysqldump when the binary is available; fall back to PDO.
        $binary = trim((string) @shell_exec('command -v mysqldump 2>/dev/null'));
        if ($binary !== '' && ! empty($config['database'])) {
            $command = escapeshellarg($binary)
                .' --host='.escapeshellarg((string) ($config['host'] ?? '127.0.0.1'))
                .' --port='.escapeshellarg((string) ($config['port'] ?? '3306'))
                .' --user='.escapeshellarg((string) ($config['username'] ?? ''))
                .' --password='.escapeshellarg((string) ($config['password'] ?? ''))
                .' --single-transaction --skip-lock-tables '
                .escapeshellarg((string) $config['database']).' 2>/dev/null';
            $output = @shell_exec($command);
            if (is_string($output) && str_contains($output, 'CREATE TABLE')) {
                return $output;
            }
        }

        $pdo = DB::connection($this->connection)->getPdo();
        $sql = "-- Hospital HMS MySQL backup ".now()->toIso8601String()."\nSET FOREIGN_KEY_CHECKS=0;\n";
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $create = $pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(\PDO::FETCH_ASSOC);
            $sql .= 'DROP TABLE IF EXISTS `'.$table.'`;'."\n".($create['Create Table'] ?? '').";\n";
            $rows = $pdo->query('SELECT * FROM `'.$table.'`')->fetchAll(\PDO::FETCH_ASSOC);
            foreach (array_chunk($rows, 100) as $chunk) {
                foreach ($chunk as $row) {
                    $cols = implode(',', array_map(fn ($c) => '`'.$c.'`', array_keys($row)));
                    $vals = implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row)));
                    $sql .= 'INSERT INTO `'.$table.'` ('.$cols.') VALUES ('.$vals.');'."\n";
                }
            }
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        return $sql;
    }

    /* ------------------------------------------------------------------ */
    /* Files                                                               */
    /* ------------------------------------------------------------------ */

    private function countFiles(): int
    {
        $count = 0;
        foreach ($this->fileDirs as $dir => $prefix) {
            if (! File::isDirectory($dir)) {
                continue;
            }
            foreach (File::allFiles($dir, hidden: true) as $file) {
                if (! $this->isInsideBackupDir($file->getPathname())) {
                    $count++;
                }
            }
        }

        return $count;
    }

    private function addFilesToZip(ZipArchive $zip): void
    {
        foreach ($this->fileDirs as $dir => $prefix) {
            if (! File::isDirectory($dir)) {
                continue;
            }
            foreach (File::allFiles($dir, hidden: true) as $file) {
                $path = $file->getPathname();
                if ($this->isInsideBackupDir($path)) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($path, strlen(rtrim($dir, DIRECTORY_SEPARATOR)) + 1));
                $zip->addFile($path, $prefix.'/'.$relative);
            }
        }
    }

    private function isInsideBackupDir(string $path): bool
    {
        $backupReal = realpath($this->backupDir) ?: $this->backupDir;

        return str_starts_with($path, $backupReal);
    }
}
