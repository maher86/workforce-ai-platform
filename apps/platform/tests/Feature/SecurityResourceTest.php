<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Identity\ProductionSafety;
use App\Modules\Media\BoundedProbe;
use App\Modules\Media\MediaDirectory;
use App\Modules\Reporting\Report;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToCreateDirectory;
use LogicException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Tests\TestCase;

class SecurityResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_rate_limits_are_per_operation_and_not_bypassed_by_rotating_ids(): void
    {
        Route::middleware(['web', 'throttle:2,1'])->get('/synthetic-throttle/{id}', fn () => response()->json(['ok' => true]));
        Route::middleware(['web', 'throttle:2,1'])->post('/synthetic-submit', fn () => response()->json(['ok' => true]));
        $this->get('/synthetic-throttle/1')->assertOk();
        $this->get('/synthetic-throttle/2?fresh=1')->assertOk();
        $this->get('/synthetic-throttle/3')->assertStatus(429);
        $this->post('/synthetic-submit')->assertOk();
        $this->post('/synthetic-submit')->assertOk();
        $this->post('/synthetic-submit')->assertStatus(429);
    }

    public function test_untrusted_host_headers_are_rejected_before_generating_links(): void
    {
        $this->withoutVite();
        try {
            $this->app->detectEnvironment(fn () => 'production');
            $this->get('http://attacker.invalid/login')->assertStatus(400);
            $this->get('http://localhost/login')->assertOk();
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
            Request::setTrustedHosts([]);
        }
    }

    public function test_probe_output_and_errors_are_bounded_and_redacted(): void
    {
        $this->assertSame('synthetic', BoundedProbe::read(['php', '-r', 'echo "synthetic";'], 1024));
        foreach (['fwrite(STDOUT, str_repeat("x", 1000000)); sleep(20);', 'fwrite(STDERR, "PRIVATE SYNTHETIC DIAGNOSTIC"); exit(1);'] as $source) {
            $started = microtime(true);
            try {
                BoundedProbe::read(['php', '-r', $source], 1024);
                $this->fail('Unbounded or failing probe accepted');
            } catch (RuntimeException $error) {
                $this->assertSame('media_probe_failed', $error->getMessage());
                $this->assertNull($error->getPrevious());
                $this->assertLessThan(8, microtime(true) - $started);
            }
        }
    }

    public function test_production_configuration_rejects_unsafe_defaults_without_exposing_values(): void
    {
        config(['app.url' => 'https://synthetic.example', 'app.debug' => false, 'session.secure' => true, 'session.http_only' => true, 'session.same_site' => 'lax', 'session.driver' => 'redis', 'database.default' => 'pgsql', 'database.connections.pgsql.url' => null, 'database.connections.pgsql.password' => 'synthetic-production-config-only', 'queue.default' => 'redis', 'cache.default' => 'redis']);
        ProductionSafety::check();
        $this->assertTrue(true);
        foreach ([['app.debug', true], ['app.url', 'http://synthetic.example'], ['session.secure', false], ['session.http_only', false], ['database.connections.pgsql.password', 'local-development-only'], ['database.connections.pgsql.url', 'postgresql://synthetic:password@localhost/workforce'], ['database.connections.pgsql.url', 'postgresql://synthetic:synthetic-production-config-only@localhost/workforce?password=password'], ['queue.default', 'sync'], ['cache.default', 'array']] as [$setting, $unsafe]) {
            $old = config($setting);
            config([$setting => $unsafe]);
            try {
                ProductionSafety::check();
                $this->fail('Unsafe production setting accepted');
            } catch (LogicException $error) {
                $this->assertStringStartsWith('Unsafe production configuration:', $error->getMessage());
                $this->assertStringNotContainsString('synthetic.example', $error->getMessage());
            } finally {
                config([$setting => $old]);
            }
        }
    }

    public function test_media_process_deadline_is_enforced_without_raw_diagnostics(): void
    {
        $started = microtime(true);
        try {
            BoundedProbe::read(['php', '-r', 'usleep(500000);'], 1024, 0.05);
            $this->fail('Media process exceeded its deadline');
        } catch (RuntimeException $error) {
            $this->assertSame('media_probe_timeout', $error->getMessage());
            $this->assertNull($error->getPrevious());
            $this->assertLessThan(2, microtime(true) - $started);
        }
    }

    public function test_concurrent_media_directory_creation_succeeds_but_real_storage_failure_is_not_hidden(): void
    {
        Storage::fake('reports');
        $real = Storage::disk('reports');
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('makeDirectory')->with('.incoming')->once()->andReturnUsing(function () use ($real): void {
            // The competing request creates the directory after our initial check.
            $real->makeDirectory('.incoming');
            throw UnableToCreateDirectory::atLocation('synthetic-private-location', 'File exists');
        });
        $disk->shouldReceive('directoryExists')->with('.incoming')->once()->andReturnUsing(fn () => $real->directoryExists('.incoming'));
        $disk->shouldReceive('makeDirectory')->with('synthetic-failure')->once()->andThrow(UnableToCreateDirectory::atLocation('synthetic-private-location', 'Permission denied'));
        $disk->shouldReceive('directoryExists')->with('synthetic-failure')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('reports')->andReturn($disk);
        MediaDirectory::ensure('.incoming');
        $this->assertTrue($real->directoryExists('.incoming'));
        try {
            MediaDirectory::ensure('synthetic-failure');
            $this->fail('A real storage failure must not be hidden');
        } catch (RuntimeException $error) {
            $this->assertSame('media_directory_unavailable', $error->getMessage());
            $this->assertNull($error->getPrevious());
        }
    }

    public function test_export_uses_bounded_batches_and_rejects_floods_and_foreign_company(): void
    {
        $owner = User::factory()->create();
        $work = app(ManageWorkforce::class);
        $tenant = $work->createTenant($owner, 'Synthetic export company');
        $employee = $work->addEmployee($owner, $tenant->id, '=Synthetic formula');
        $rows = [];
        for ($i = 0; $i < 405; $i++) {
            $rows[] = ['tenant_id' => $tenant->id, 'membership_id' => $employee->id, 'submission_key' => Str::uuid(), 'content_hash' => str_repeat('a', 64), 'source_text' => '=SYNTHETIC()', 'created_at' => now(), 'updated_at' => now()];
        }
        Report::query()->insert($rows);
        $csv = $this->actingAs($owner)->get('/tenants/'.$tenant->id.'/reports/export')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(406, $lines);
        $ids = [];
        foreach (array_slice($lines, 1) as $line) {
            $columns = str_getcsv($line, escape: '');
            $ids[] = $columns[0];
            $this->assertSame("'=Synthetic formula", $columns[1]);
            $this->assertSame("'=SYNTHETIC()", $columns[6]);
        }
        $this->assertCount(405, array_unique($ids));
        $this->get('/tenants/'.$tenant->id.'/reports/export')->assertOk()->streamedContent();
        $this->get('/tenants/'.$tenant->id.'/reports/export')->assertStatus(429);
        $foreignOwner = User::factory()->create();
        $foreign = $work->createTenant($foreignOwner, 'Synthetic other export company');
        $this->actingAs($foreignOwner)->get('/tenants/'.$tenant->id.'/reports/export')->assertNotFound();
        $this->get('/tenants/'.$foreign->id.'/reports/export')->assertOk();
    }
}
