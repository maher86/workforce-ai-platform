<?php

namespace App\Console\Commands;

use App\Modules\Media\MediaInventory;
use App\Modules\Media\MediaScratch;
use App\Modules\Media\MediaStore;
use Illuminate\Console\Command;
use RuntimeException;

class SnapshotReportMedia extends Command
{
    protected $signature = 'reports:media-snapshot {directory} {--restore : Restore only into an isolated non-production runtime}';

    protected $description = 'Capture or restore verified bytes for every DB media reference while writers are stopped';

    public function handle(MediaStore $store): int
    {
        $directory = realpath((string) $this->argument('directory'));
        $base = realpath(storage_path('app/private'));
        if ($directory === false || $base === false || ! str_starts_with($directory, $base.DIRECTORY_SEPARATOR.'backup-media.') || is_link((string) $this->argument('directory'))) {
            throw new RuntimeException('backup_directory_invalid');
        }
        $restore = (bool) $this->option('restore');
        if ($restore && app()->isProduction()) {
            throw new RuntimeException('restore_requires_isolated_runtime');
        }
        if ($restore && ! is_file($directory.'/complete')) {
            throw new RuntimeException('backup_incomplete');
        }
        if (! $restore && count(scandir($directory) ?: []) !== 2) {
            throw new RuntimeException('backup_directory_not_empty');
        }
        $count = 0;
        foreach (MediaInventory::rows() as [$type, $row]) {
            $reference = (string) $row->getAttribute(MediaInventory::column($type));
            // Only DB references select files/destinations; snapshot input cannot introduce new keys.
            $name = hash('sha256', $reference);
            $file = $directory.'/'.$name;
            if ($restore) {
                $metadata = json_decode((string) file_get_contents($file.'.json', false, null, 0, 8192), true, 16, JSON_THROW_ON_ERROR);
                if (! is_array($metadata) || ! is_int($metadata['bytes'] ?? null) || $metadata['bytes'] < 1 || $metadata['bytes'] > MediaStore::MAX_BYTES || ! is_string($metadata['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $metadata['sha256'])) {
                    throw new RuntimeException('backup_metadata_invalid');
                }
                $restoredBytes = filesize($file);
                $restoredHash = hash_file('sha256', $file);
                if ($restoredBytes === false || $restoredHash === false) {
                    throw new RuntimeException('backup_integrity_failed');
                }
                if (($metadata['reference'] ?? null) !== $reference || $metadata['bytes'] !== $restoredBytes || ! hash_equals($metadata['sha256'], $restoredHash)) {
                    throw new RuntimeException('backup_integrity_failed');
                }
                if (in_array($type, ['media', 'summary'], true) && ((int) $row->getAttribute('bytes') !== $metadata['bytes'] || ! hash_equals((string) $row->getAttribute('sha256'), $metadata['sha256']))) {
                    throw new RuntimeException('backup_evidence_mismatch');
                }
                $store->publish($file, $reference, $metadata['bytes'], $metadata['sha256']);
            } elseif (! is_file($file)) {
                $scratch = new MediaScratch;
                try {
                    $local = $scratch->localize($reference);
                    $sourceBytes = filesize($local);
                    $sourceHash = hash_file('sha256', $local);
                    if ($sourceBytes === false || $sourceHash === false) {
                        throw new RuntimeException('backup_integrity_failed');
                    }
                    if ((in_array($type, ['media', 'summary'], true) && (! hash_equals((string) $row->getAttribute('sha256'), $sourceHash) || (int) $row->getAttribute('bytes') !== $sourceBytes)) || ($type === 'asset' && (int) $row->getAttribute('bytes') !== $sourceBytes)) {
                        throw new RuntimeException('backup_evidence_mismatch');
                    }
                    if (! copy($local, $file)) {
                        throw new RuntimeException('backup_copy_failed');
                    }
                    chmod($file, 0600);
                    $copiedBytes = filesize($file);
                    $copiedHash = hash_file('sha256', $file);
                    if ($copiedBytes === false || $copiedHash === false) {
                        throw new RuntimeException('backup_integrity_failed');
                    }
                    $metadata = ['reference' => $reference, 'bytes' => $copiedBytes, 'sha256' => $copiedHash];
                    if (! hash_equals($sourceHash, $copiedHash) || file_put_contents($file.'.json', json_encode($metadata, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
                        throw new RuntimeException('backup_integrity_failed');
                    }
                    chmod($file.'.json', 0600);
                } finally {
                    $scratch->close();
                }
            }
            $count++;
        }
        if (! $restore && file_put_contents($directory.'/complete', (string) $count, LOCK_EX) === false) {
            throw new RuntimeException('backup_incomplete');
        }
        $this->info(($restore ? 'Restored' : 'Captured').': '.$count.' references.');

        return self::SUCCESS;
    }
}
