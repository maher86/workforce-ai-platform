<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\DeviceKey;
use App\Modules\Identity\EmployeeActivation;
use App\Modules\Identity\EmployeeDevice;
use App\Modules\Identity\EmployeeInvitation;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Reporting\Report;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SingleEmployeeDeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_policy_migration_keeps_newest_valid_device_and_preserves_history(): void
    {
        [$owner, $tenant, $member] = $this->team();
        $migration = require database_path('migrations/2026_11_15_000001_enforce_single_employee_device.php');
        $migration->down();
        $ids = [];
        foreach ([[-3, 10], [-2, -1], [-1, 10]] as [$created, $expires]) {
            $ids[] = DB::table('employee_devices')->insertGetId(['tenant_id' => $tenant->id, 'membership_id' => $member->id,
                'token_hash' => hash('sha256', Str::random(64)), 'expires_at' => now()->addDays($expires), 'created_at' => now()->addDays($created), 'updated_at' => now()]);
        }
        $migration->up();
        $this->assertSame($ids[2], EmployeeDevice::query()->whereNull('revoked_at')->sole()->id);
        $this->assertDatabaseCount('employee_devices', 3);
        $this->assertSame(2, DB::table('audit_entries')->where('action', 'device.single_device_retired')->count());
    }

    public function test_android_activation_uses_signed_fresh_navigation_instead_of_replaying_post_proof(): void
    {
        [$owner, $tenant, $member] = $this->team();
        [$key, $public] = $this->key();
        $token = app(EmployeeActivation::class)->issue($owner, $tenant->id, $member->id, 'android');
        $this->withHeaders(['X-Inertia' => 'true'])->post('/employee/activate', ['token' => $token, 'public_key' => $public,
            'signature' => $this->signed($key, DeviceKey::activationMessage($token, $public))])->assertStatus(409)->assertHeader('X-Inertia-Location', '/employee')->assertCookie('workforce_device');
    }

    private function team(): array
    {
        $owner = User::factory()->create();
        $tenant = app(ManageWorkforce::class)->createTenant($owner, 'Synthetic device workspace');

        return [$owner, $tenant, app(ManageWorkforce::class)->addEmployee($owner, $tenant->id, 'Synthetic person')];
    }

    public function test_employee_locale_switch_requires_fresh_signed_employee_route_and_preserves_binding(): void
    {
        $this->withoutVite();
        [, , $member, $grant, $key] = $this->android();
        $this->withCookie('workforce_device', $grant['token'])->withHeaders($this->headers($key))->get('/employee')->assertOk();
        $target = '/employee/locale';
        $this->withHeaders($this->headers($key))->post($target, ['locale' => 'en'])->assertUnauthorized();
        $this->assertNotSame('en', session('ui_locale'));
        $this->withHeaders([...$this->headers($key, 'POST', $target), 'X-Inertia' => 'true'])->post($target, ['locale' => 'en'])->assertStatus(409)->assertHeader('X-Inertia-Location', url('/employee'))->assertCookie('workforce_locale');
        $this->flushHeaders();
        $this->withHeaders($this->headers($key))->get('/employee')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('uiLocale', 'en'));
        $this->withHeaders([...$this->headers($key, 'POST', $target), 'X-Inertia' => 'true'])->post($target, ['locale' => 'ar'])->assertStatus(409);
        $this->flushHeaders();
        $this->withHeaders($this->headers($key))->get('/employee')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('uiLocale', 'ar'));
        $this->assertSame($member->user_id, auth()->id());
        $this->assertDatabaseHas('employee_devices', ['id' => $grant['device']->id, 'revoked_at' => null]);
        $this->assertDatabaseCount('employee_devices', 1);
    }

    public function test_employee_locale_does_not_bypass_csrf_or_accept_invalid_locales(): void
    {
        $this->withoutVite();
        [, , , $grant, $key] = $this->android();
        $this->app->singleton(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $target = '/employee/locale';
        $this->withCookie('workforce_device', $grant['token'])->withHeaders($this->headers($key))->get('/employee')->assertOk();
        $csrf = session()->token();
        $this->withHeaders($this->headers($key, 'POST', $target))->post($target, ['locale' => 'en'])->assertStatus(419);
        $this->assertNotSame('en', session('ui_locale'));
        $this->withHeaders($this->headers($key, 'POST', $target))->post($target, ['locale' => 'invalid', '_token' => $csrf])->assertSessionHasErrors('locale');
        $this->withHeaders($this->headers($key, 'POST', $target))->post($target, ['locale' => 'en', '_token' => $csrf])->assertOk()->assertJsonPath('redirect', url('/employee'));
        $this->assertSame('en', session('ui_locale'));
    }

    private function key(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $pem = openssl_pkey_get_details($key)['key'];
        $public = str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n", "\r"], '', $pem);

        return [$key, $public];
    }

    private function signed($key, string $message): string
    {
        openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256);

        return base64_encode($signature);
    }

    private function android(): array
    {
        [$owner, $tenant, $member] = $this->team();
        [$key, $public] = $this->key();
        $service = app(EmployeeActivation::class);
        $token = $service->issue($owner, $tenant->id, $member->id, 'android');
        $grant = $service->consume($token, $public, $this->signed($key, DeviceKey::activationMessage($token, $public)));

        return [$owner, $tenant, $member, $grant, $key];
    }

    private function headers($key, string $method = 'GET', string $target = '/employee', ?string $time = null): array
    {
        $time ??= (string) now()->timestamp;
        $nonce = bin2hex(random_bytes(16));

        return ['X-Workforce-Time' => $time, 'X-Workforce-Nonce' => $nonce,
            'X-Workforce-Proof' => $this->signed($key, DeviceKey::requestMessage($method, $target, $time, $nonce))];
    }

    public function test_new_qr_and_forged_unused_invitation_cannot_create_second_device(): void
    {
        [$owner, $tenant, $member] = $this->team();
        $service = app(EmployeeActivation::class);
        $grant = $service->consume($service->issue($owner, $tenant->id, $member->id));
        try {
            $service->issue($owner, $tenant->id, $member->id);
            $this->fail('Must use transfer');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('device', $exception->errors());
        }
        $token = Str::random(64);
        EmployeeInvitation::query()->create(['tenant_id' => $tenant->id, 'membership_id' => $member->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(5)]);
        try {
            $service->consume($token);
            $this->fail('Second consume must fail');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('token', $exception->errors());
        }
        $this->assertNull($grant['device']->fresh()->revoked_at);
        $this->assertSame(1, EmployeeDevice::query()->whereNull('revoked_at')->count());
        $this->assertNull(EmployeeInvitation::query()->where('token_hash', hash('sha256', $token))->first()->used_at);
    }

    public function test_database_constraint_is_a_second_line_of_defense(): void
    {
        [$owner, $tenant, $member] = $this->team();
        app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($owner, $tenant->id, $member->id));
        $this->expectException(QueryException::class);
        DB::transaction(fn () => EmployeeDevice::query()->create(['tenant_id' => $tenant->id, 'membership_id' => $member->id, 'token_hash' => hash('sha256', Str::random(64)), 'expires_at' => now()->addDay()]));
    }

    public function test_manager_transfer_requires_confirmation_and_fresh_device_and_preserves_history(): void
    {
        [$owner, $tenant, $member] = $this->team();
        $service = app(EmployeeActivation::class);
        $grant = $service->consume($service->issue($owner, $tenant->id, $member->id));
        $url = '/tenants/'.$tenant->id.'/employees/'.$member->id.'/transfer';
        $this->actingAs($owner)->postJson($url, ['expected_device_id' => $grant['device']->id, 'device_mode' => 'browser'])->assertUnprocessable();
        $this->postJson($url, ['confirmed' => true, 'expected_device_id' => $grant['device']->id + 100, 'device_mode' => 'browser'])->assertUnprocessable();
        $this->assertNull($grant['device']->fresh()->revoked_at);
        $this->post($url, ['confirmed' => true, 'expected_device_id' => $grant['device']->id, 'device_mode' => 'browser'])->assertRedirect()->assertSessionHas('activation.url');
        $this->assertNotNull($grant['device']->fresh()->revoked_at);
        $token = explode('#', session('activation.url'))[1];
        $new = $service->consume($token);
        $this->postJson($url, ['confirmed' => true, 'expected_device_id' => $grant['device']->id, 'device_mode' => 'browser'])->assertUnprocessable();
        $this->assertNull($new['device']->fresh()->revoked_at);
        $this->assertDatabaseCount('employee_devices', 2);
        $this->assertDatabaseHas('audit_entries', ['action' => 'device.transfer_revoked', 'entity_id' => $grant['device']->id]);
    }

    public function test_foreign_tenant_transfer_and_employee_transfer_are_denied(): void
    {
        [$owner, $tenant] = $this->team();
        [$otherOwner, $otherTenant, $other] = $this->team();
        $grant = app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($otherOwner, $otherTenant->id, $other->id));
        $payload = ['confirmed' => true, 'expected_device_id' => $grant['device']->id, 'device_mode' => 'browser'];
        $this->actingAs($owner)->post('/tenants/'.$tenant->id.'/employees/'.$other->id.'/transfer', $payload)->assertNotFound();
        $this->post('/tenants/'.$otherTenant->id.'/employees/'.$other->id.'/transfer', $payload)->assertNotFound();
        $this->assertNull($grant['device']->fresh()->revoked_at);
    }

    public function test_android_requires_possession_before_consuming_and_rejects_cookie_only_copy(): void
    {
        [$owner, $tenant, $member] = $this->team();
        [$key, $public] = $this->key();
        $service = app(EmployeeActivation::class);
        $token = $service->issue($owner, $tenant->id, $member->id, 'android');
        $this->post('/employee/activate', ['token' => $token])->assertSessionHasErrors('token');
        $this->assertDatabaseCount('employee_devices', 0);
        $grant = $service->consume($token, $public, $this->signed($key, DeviceKey::activationMessage($token, $public)));
        $this->withCookie('workforce_device', $grant['token'])->get('/employee')->assertUnauthorized()->assertJsonPath('code', 'DEVICE_PROOF_REQUIRED');
        $this->assertGuest();
        $this->get('/employee/connect')->assertUnauthorized();
        $this->withHeaders($this->headers($key))->get('/employee')->assertOk();
        $this->assertAuthenticatedAs($grant['user']);
    }

    public function test_signed_requests_reject_replay_wrong_key_method_target_stale_time_and_revocation(): void
    {
        [$owner, $tenant, $member, $grant, $key] = $this->android();
        [$foreignKey] = $this->key();
        $this->withCookie('workforce_device', $grant['token']);
        foreach ([$this->headers($foreignKey), $this->headers($key, 'POST'), $this->headers($key, 'GET', '/employee/history'), $this->headers($key, 'GET', '/employee', (string) now()->subMinutes(11)->timestamp)] as $headers) {
            $this->withHeaders($headers)->get('/employee')->assertUnauthorized();
        }
        $headers = $this->headers($key);
        $this->withHeaders($headers)->get('/employee')->assertOk();
        $this->withHeaders($headers)->get('/employee')->assertUnauthorized();
        $this->assertDatabaseCount('employee_device_proofs', 1);
        app(ManageWorkforce::class)->revokeAccess($owner, $tenant->id, $member->id);
        $this->withHeaders($this->headers($key))->get('/employee')->assertRedirect('/employee/connect');
    }

    public function test_expired_device_can_be_replaced_and_pruning_never_removes_devices(): void
    {
        [$owner, $tenant, $member, $grant, $key] = $this->android();
        $this->withCookie('workforce_device', $grant['token'])->withHeaders($this->headers($key))->get('/employee')->assertOk();
        $this->travel(21)->minutes();
        $this->artisan('devices:prune-proofs')->assertSuccessful();
        $this->assertDatabaseCount('employee_device_proofs', 0);
        $this->assertDatabaseCount('employee_devices', 1);
        $grant['device']->update(['expires_at' => now()->subSecond()]);
        $new = app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($owner, $tenant->id, $member->id));
        $this->assertNotNull($grant['device']->fresh()->revoked_at);
        $this->assertNull($new['device']->revoked_at);
    }

    public function test_android_personal_photo_requires_fresh_proof_and_signed_post_redirect_does_not_replay_it(): void
    {
        $this->withoutVite();
        Storage::fake('reports');
        [, $tenant, $member, $grant, $key] = $this->android();
        $path = 'profiles/'.$tenant->id.'/'.$member->id.'/synthetic.jpg';
        Storage::disk('reports')->put($path, 'synthetic image');
        $member->update(['profile_photo_path' => $path]);
        $photo = '/employee/profile/photo';
        $this->withCookie('workforce_device', $grant['token'])->get($photo)->assertUnauthorized();
        $this->withHeaders($this->headers($key, 'GET', $photo))->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        // A validation redirect is also a new navigation, never the POST proof reused as GET.
        $this->withHeaders(array_merge($this->headers($key, 'POST', '/employee/profile'), ['X-Inertia' => 'true']))
            ->post('/employee/profile', [])->assertStatus(409)->assertHeader('X-Inertia-Location', '/employee');
        $this->flushHeaders();
        $this->withHeaders($this->headers($key))->get('/employee')->assertOk();
        [, $foreign] = $this->team();
        $target = '/tenants/'.$foreign->id.'/team';
        $this->withHeaders($this->headers($key, 'GET', $target))->get($target)->assertRedirect('/employee');
    }

    public function test_upload_receipt_requires_the_native_key_and_exact_query_signature(): void
    {
        [, $tenant, $member, $grant, $key] = $this->android();
        $report = Report::query()->create(['tenant_id' => $tenant->id, 'membership_id' => $member->id,
            'submission_key' => Str::uuid(), 'content_hash' => str_repeat('a', 64)])->fresh();
        $url = '/employee/upload-receipt?key='.$report->submission_key;
        $this->withCookie('workforce_device', $grant['token'])->withCredentials()->getJson($url)->assertUnauthorized();
        $this->withHeaders($this->headers($key, 'GET', $url))->getJson($url)->assertOk()->assertJsonPath('id', $report->id);
        $this->withHeaders($this->headers($key, 'GET', '/employee/upload-receipt'))->getJson($url)->assertUnauthorized();
    }

    public function test_android_submission_preserves_created_receipt_and_idempotent_retry(): void
    {
        Queue::fake();
        [, $tenant, $member, $grant, $key] = $this->android();
        $target = '/employee/reports';
        $payload = ['submission_key' => (string) Str::uuid(), 'text' => 'Synthetic source; quantity and completion unknown.'];
        $this->withCookie('workforce_device', $grant['token'])->withCredentials();
        $response = $this->withHeaders($this->headers($key, 'POST', $target))->postJson($target, $payload)->assertCreated()->assertJsonMissingPath('redirect');
        $report = Report::query()->where('tenant_id', $tenant->id)->where('membership_id', $member->id)->sole();
        $response->assertJsonPath('id', $report->id);
        $this->withHeaders($this->headers($key, 'POST', $target))->postJson($target, $payload)->assertCreated()->assertJsonPath('id', $report->id);
        $this->assertDatabaseCount('reports', 1);
        $receipt = '/employee/upload-receipt?key='.$payload['submission_key'];
        $this->withHeaders($this->headers($key, 'GET', $receipt))->getJson($receipt)->assertOk()->assertJsonPath('id', $report->id);
    }
}
