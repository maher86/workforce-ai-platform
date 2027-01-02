<?php

namespace App\Console\Commands;

use App\Modules\Media\MediaInventory;
use App\Modules\Media\MediaStore;
use App\Modules\Reporting\ReportLocks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MigrateReportMedia extends Command
{
    protected $signature = 'reports:migrate-media {--tenant= : Required company scope} {--apply} {--rollback}';

    protected $description = 'Dry-run-first verified media copy/activation; never delete either copy';

    public function handle(MediaStore $store): int
    {
        $tenant = filter_var($this->option('tenant'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $tenant || (! $this->option('rollback') && config('media.backend') !== 's3')) {
            $this->error('An explicit tenant and S3 target configuration are required.');

            return self::FAILURE;
        }
        $count = 0;
        foreach (MediaInventory::rows($tenant) as [$type, $row]) {
            $column = MediaInventory::column($type);
            $lock = in_array($type, ['profile', 'summary'], true) ? Cache::lock('media-'.$type.':'.$tenant.':'.$row->getKey(), 120) : ReportLocks::make($tenant, (int) $row->getAttribute('report_id'));
            $lock->block(5, function () use ($store, $tenant, $type, $row, $column, &$count): void {
                // DB row locks also serialize profile replacements. ReportLocks serialize source jobs/edits.
                DB::transaction(function () use ($store, $tenant, $type, $row, $column, &$count): void {
                    $current = $row->newQuery()->where('tenant_id', $tenant)->whereKey($row->getKey())->lockForUpdate()->first();
                    if (! $current || ! $current->getAttribute($column)) {
                        return;
                    }
                    $path = (string) $current->getAttribute($column);
                    $ledger = DB::table('media_storage_moves')->where('tenant_id', $tenant)->where('entity_type', $type)->where('entity_id', $row->getKey());
                    // Profile rows can acquire a new immutable file after an earlier migration.
                    $ledger->where($this->option('rollback') ? 'remote_path' : 'local_path', $path);
                    $move = $ledger->first();
                    if ($this->option('rollback')) {
                        if (! $move || $path !== $move->remote_path) {
                            return;
                        }
                        $count++;
                        if ($this->option('apply')) {
                            $store->verify($move->local_path, $move->bytes, $move->sha256);
                            $current->setAttribute($column, $move->local_path)->save();
                            $ledger->update(['activated_at' => null]);
                        }

                        return;
                    }
                    if (str_starts_with($path, 's3:')) {
                        return;
                    }
                    $count++;
                    if (! $this->option('apply')) {
                        return;
                    }
                    $source = Storage::disk('reports')->path($path);
                    $bytes = filesize($source);
                    $hash = hash_file('sha256', $source);
                    if ($bytes === false || $hash === false) {
                        throw new RuntimeException('migration_source_unavailable');
                    }
                    if ((in_array($type, ['media', 'summary'], true) && (! hash_equals((string) $current->getAttribute('sha256'), $hash) || (int) $current->getAttribute('bytes') !== $bytes)) || ($type === 'asset' && (int) $current->getAttribute('bytes') !== $bytes)) {
                        throw new RuntimeException('migration_evidence_mismatch');
                    }
                    if ($move && ($path !== $move->local_path || $hash !== $move->sha256)) {
                        throw new RuntimeException('migration_source_changed');
                    }
                    $remote = $move->remote_path ?? $store->reference($path);
                    $store->publish($source, $remote, $bytes, $hash);
                    if (! $move) {
                        DB::table('media_storage_moves')->insert(['tenant_id' => $tenant, 'entity_type' => $type, 'entity_id' => $row->getKey(), 'local_path' => $path, 'remote_path' => $remote, 'bytes' => $bytes, 'sha256' => $hash, 'activated_at' => now()]);
                    } else {
                        $ledger->update(['activated_at' => now()]);
                    }
                    $current->setAttribute($column, $remote)->save();
                });
            });
        }
        $this->info(($this->option('apply') ? 'Applied' : 'Dry run').': '.$count.' references. Local and remote copies retained.');

        return self::SUCCESS;
    }
}
