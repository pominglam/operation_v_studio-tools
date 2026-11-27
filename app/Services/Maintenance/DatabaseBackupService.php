<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

final class DatabaseBackupService
{
    /**
     * @return array{driver: string, path: string, filename: string}
     */
    public function backup(): array
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();

        $timestamp = now()->format('Ymd-His');
        $prefix = Str::snake((string) config('app.name', 'pricing_tool'));
        if ($prefix === '') {
            $prefix = 'pricing_tool';
        }

        $dir = storage_path('backups');
        File::ensureDirectoryExists($dir);

        $this->assertDiskSpaceBeforeBackup($dir);

        if ($driver === 'sqlite') {
            $db = $this->backupSqlite($timestamp, $prefix);

            return $this->bundleWithImages($db, $timestamp, $prefix);
        }

        if ($driver === 'mysql') {
            $db = $this->backupMysql($conn, $timestamp, $prefix);

            return $this->bundleWithImages($db, $timestamp, $prefix);
        }

        throw new \RuntimeException("Unsupported database driver for backup: {$driver}");
    }

    /**
     * @param  array{driver: string, path: string, filename: string}  $dbBackup
     * @return array{driver: string, path: string, filename: string}
     */
    private function bundleWithImages(array $dbBackup, string $timestamp, string $prefix): array
    {
        $bundleFilename = "{$prefix}-{$timestamp}.zip";
        $bundleDest = storage_path("backups/{$bundleFilename}");

        $sqlBytes = File::exists($dbBackup['path']) ? (int) File::size($dbBackup['path']) : 0;
        $this->assertDiskSpaceForBundle(dirname($bundleDest), $sqlBytes, $this->estimateExternalAssetImageBytes());

        $zip = new \ZipArchive;
        $ok = $zip->open($bundleDest, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        if ($ok !== true) {
            throw new \RuntimeException('Failed to create backup archive.');
        }

        $imageTarPath = $this->createExternalAssetImagesTar($timestamp, $prefix);

        $closed = false;
        try {
            $zip->addFile($dbBackup['path'], 'db/'.$dbBackup['filename']);
            if ($imageTarPath !== null) {
                $zip->addFile($imageTarPath, 'storage-app-external-assets.tar');
            }
        } finally {
            $closed = $zip->close();
            if ($imageTarPath !== null) {
                try {
                    File::delete($imageTarPath);
                } catch (\Throwable) {
                    // ignore
                }
            }
        }

        if (! $closed) {
            try {
                File::delete($bundleDest);
            } catch (\Throwable) {
                // ignore
            }

            throw new \RuntimeException($this->zipCloseFailureMessage(dirname($bundleDest)));
        }

        // Best-effort cleanup: the bundle is the canonical backup artifact.
        try {
            File::delete($dbBackup['path']);
        } catch (\Throwable) {
            // ignore
        }

        return [
            'driver' => $dbBackup['driver'],
            'path' => $bundleDest,
            'filename' => $bundleFilename,
        ];
    }

    /**
     * Pack external asset images into a single tar (avoids ZipArchive failures with tens of thousands of addFile entries).
     */
    private function createExternalAssetImagesTar(string $timestamp, string $prefix): ?string
    {
        $paths = $this->listExternalAssetImageStoragePaths();
        if ($paths === []) {
            return null;
        }

        $listFile = storage_path("backups/{$prefix}-{$timestamp}-images.list");
        $tarPath = storage_path("backups/{$prefix}-{$timestamp}-images.tar");
        $storageRoot = Storage::disk('local')->path('');

        $lines = [];
        foreach ($paths as $p) {
            $lines[] = str_replace('\\', '/', $p);
        }
        File::put($listFile, implode("\n", $lines)."\n");

        $process = new Process([
            'tar',
            '--create',
            '--file='.$tarPath,
            '--directory='.$storageRoot,
            '--files-from='.$listFile,
            '--ignore-failed-read',
        ]);
        $process->setTimeout(null);
        $process->run();

        try {
            File::delete($listFile);
        } catch (\Throwable) {
            // ignore
        }

        if (! $process->isSuccessful()) {
            try {
                File::delete($tarPath);
            } catch (\Throwable) {
                // ignore
            }

            throw new ProcessFailedException($process);
        }

        if (! File::isFile($tarPath)) {
            throw new \RuntimeException('Image tar for backup was not created.');
        }

        $tarBytes = (int) File::size($tarPath);
        $expectedBytes = $this->sumExternalAssetImageFileBytes($paths);
        if ($expectedBytes > 1_048_576 && $tarBytes < (int) ($expectedBytes * 0.5)) {
            try {
                File::delete($tarPath);
            } catch (\Throwable) {
                // ignore
            }

            throw new \RuntimeException(sprintf(
                'Image tar for backup is unexpectedly small (%s vs ~%s source). Check storage paths and disk space.',
                $this->formatBytes($tarBytes),
                $this->formatBytes($expectedBytes),
            ));
        }

        return $tarPath;
    }

    /**
     * @return list<string> paths relative to storage/app
     */
    private function listExternalAssetImageStoragePaths(): array
    {
        $rawPaths = DB::table('product_external_assets')
            ->where(function ($q): void {
                $q->where('kind', '=', 'image')
                    ->orWhere('mime_type', 'like', 'image/%');
            })
            ->pluck('storage_path')
            ->all();

        $paths = [];
        $disk = Storage::disk('local');

        foreach ($rawPaths as $p) {
            $safe = $this->sanitizeStorageRelativePath(is_string($p) ? $p : '');
            if ($safe === null || ! $disk->exists($safe)) {
                continue;
            }

            $abs = $disk->path($safe);
            if (is_string($abs) && $abs !== '' && File::isFile($abs)) {
                $paths[] = $safe;
            }
        }

        $paths = array_values(array_unique($paths));
        sort($paths, SORT_STRING);

        return $paths;
    }

    /**
     * @param  list<string>  $paths  relative to the local disk root
     */
    private function sumExternalAssetImageFileBytes(array $paths): int
    {
        $disk = Storage::disk('local');
        $total = 0;

        foreach ($paths as $p) {
            if (! $disk->exists($p)) {
                continue;
            }

            $abs = $disk->path($p);
            if (is_string($abs) && File::isFile($abs)) {
                $total += (int) File::size($abs);
            }
        }

        return $total;
    }

    private function assertDiskSpaceBeforeBackup(string $targetDir): void
    {
        $this->assertDiskSpaceForBundle(
            $targetDir,
            $this->estimateSqlDumpBytes(),
            $this->estimateExternalAssetImageBytes(),
        );
    }

    private function assertDiskSpaceForBundle(string $targetDir, int $sqlBytes, int $imageBytes = 0): void
    {
        $free = disk_free_space($targetDir);
        if ($free === false) {
            return;
        }

        $configuredMin = max(0, (int) config('database_backup.min_free_bytes', 12_000_000_000));
        $bundleEstimate = $sqlBytes + $imageBytes;
        $required = max(
            $configuredMin,
            $bundleEstimate + (int) ($bundleEstimate * 0.15) + (512 * 1024 * 1024),
        );

        if ($free < $required) {
            throw new \RuntimeException(sprintf(
                'Insufficient disk space for backup bundle in %s: %s free, need at least %s (estimated SQL %s + images %s + margin). Purge old backups (db:backup:purge) or free space on the storage volume.',
                $targetDir,
                $this->formatBytes((int) $free),
                $this->formatBytes((int) $required),
                $this->formatBytes($sqlBytes),
                $this->formatBytes($imageBytes),
            ));
        }
    }

    private function estimateSqlDumpBytes(): int
    {
        $configured = (int) config('database_backup.estimated_sql_bytes', 0);
        if ($configured > 0) {
            return $configured;
        }

        $dir = storage_path('backups');
        $newest = 0;
        foreach (glob($dir.'/*.sql') ?: [] as $path) {
            if (! is_string($path) || ! File::isFile($path)) {
                continue;
            }
            $newest = max($newest, (int) File::size($path));
        }

        if ($newest > 0) {
            return $newest;
        }

        return 128 * 1024 * 1024;
    }

    private function estimateExternalAssetImageBytes(): int
    {
        $paths = DB::table('product_external_assets')
            ->where(function ($q): void {
                $q->where('kind', '=', 'image')
                    ->orWhere('mime_type', 'like', 'image/%');
            })
            ->pluck('storage_path');

        $disk = Storage::disk('local');
        $total = 0;

        foreach ($paths as $p) {
            if (! is_string($p) || $p === '') {
                continue;
            }
            if (! $disk->exists($p)) {
                continue;
            }

            $abs = $disk->path($p);
            if (! is_string($abs) || $abs === '' || ! File::isFile($abs)) {
                continue;
            }

            $total += (int) File::size($abs);
        }

        return $total;
    }

    private function zipCloseFailureMessage(string $targetDir): string
    {
        $free = disk_free_space($targetDir);
        $freeText = $free === false ? 'unknown' : $this->formatBytes((int) $free);

        return "Failed to finalize backup archive (ZipArchive::close I/O error). Disk free on backup volume: {$freeText}. Partial ZIP was removed; purge old backups or free disk and retry.";
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1_073_741_824) {
            return sprintf('%.2f GiB', $bytes / 1_073_741_824);
        }
        if ($bytes >= 1_048_576) {
            return sprintf('%.2f MiB', $bytes / 1_048_576);
        }

        return $bytes.' B';
    }

    private function sanitizeStorageRelativePath(string $path): ?string
    {
        $p = str_replace('\\', '/', trim($path));
        $p = ltrim($p, '/');

        if ($p === '' || str_ends_with($p, '/')) {
            return null;
        }
        if (str_contains($p, '../') || str_contains($p, '..\\')) {
            return null;
        }
        if (strlen($p) > 500) {
            return null;
        }

        return $p;
    }

    /**
     * @return array{driver: string, path: string, filename: string}
     */
    private function backupSqlite(string $timestamp, string $prefix): array
    {
        $sqlitePath = database_path('database.sqlite');
        if (! File::exists($sqlitePath)) {
            throw new \RuntimeException("SQLite file not found at {$sqlitePath}");
        }

        $filename = "{$prefix}-{$timestamp}.sqlite";
        $dest = storage_path("backups/{$filename}");

        File::copy($sqlitePath, $dest);

        return [
            'driver' => 'sqlite',
            'path' => $dest,
            'filename' => $filename,
        ];
    }

    /**
     * @return array{driver: string, path: string, filename: string}
     */
    private function backupMysql(ConnectionInterface $conn, string $timestamp, string $prefix): array
    {
        $database = (string) config('database.connections.mysql.database');
        $host = (string) config('database.connections.mysql.host');
        $port = (string) config('database.connections.mysql.port', '3306');
        $username = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password');

        if ($database === '' || $host === '' || $username === '') {
            throw new \RuntimeException('MySQL backup requires database connection settings (host, database, username).');
        }

        $filename = "{$prefix}-{$timestamp}.sql";
        $dest = storage_path("backups/{$filename}");

        // Use MYSQL_PWD env var to avoid exposing the password in process args.
        $env = array_merge($_ENV, $_SERVER, [
            'MYSQL_PWD' => $password,
        ]);

        $process = new Process([
            'mysqldump',
            '--no-tablespaces',
            '--single-transaction',
            '--routines',
            '--triggers',
            '--host='.$host,
            '--port='.$port,
            '--user='.$username,
            '--result-file='.$dest,
            $database,
        ], null, $env);

        // Backups can be slow on some machines; don't time out.
        $process->setTimeout(null);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        if (! File::exists($dest)) {
            throw new \RuntimeException('MySQL backup failed: output file was not created.');
        }

        return [
            'driver' => 'mysql',
            'path' => $dest,
            'filename' => $filename,
        ];
    }
}
