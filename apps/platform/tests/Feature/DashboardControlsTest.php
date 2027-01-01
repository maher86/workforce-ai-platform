<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\EmployeeActivation;
use App\Modules\Identity\EmployeeContext;
use App\Modules\Identity\ManageWorkforce;
use App\Modules\Identity\Membership;
use App\Modules\Reporting\SubmitReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardControlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
    }

    private function platform(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['platform_admin' => true, 'two_factor_secret' => encrypt('SYNTHETICSECRET'), 'two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_hide_and_restore_active_or_inactive_employee_is_scoped_and_preserves_access_and_reports(): void
    {
        $service = app(ManageWorkforce::class);
        $owner = User::factory()->create();
        $company = $service->createTenant($owner, 'Synthetic visibility company');
        $member = $service->addEmployee($owner, $company->id, 'Synthetic employee');
        $employee = User::query()->findOrFail($member->user_id);
        $grant = app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($owner, $company->id, $member->id));
        $report = app(SubmitReport::class)->execute($employee, $company->id, (string) Str::uuid(), 'Synthetic retained evidence.', []);
        $foreignOwner = User::factory()->create();
        $foreign = $service->createTenant($foreignOwner, 'Foreign synthetic company');
        $foreignMember = $service->addEmployee($foreignOwner, $foreign->id, 'Foreign synthetic employee');
        $path = '/tenants/'.$company->id.'/employees/'.$member->id.'/visibility';
        $this->actingAs($foreignOwner)->post($path, ['hidden' => true])->assertNotFound();
        $this->actingAs($owner)->post('/tenants/'.$company->id.'/employees/'.$foreignMember->id.'/visibility', ['hidden' => true])->assertNotFound();
        $this->post('/tenants/'.$company->id.'/employees/'.Membership::query()->where('user_id', $owner->id)->sole()->id.'/visibility', ['hidden' => true])->assertNotFound();
        $this->post($path, ['hidden' => 'invalid'])->assertSessionHasErrors('hidden');
        $this->post($path, ['hidden' => true])->assertRedirect();
        $this->assertNotNull($member->fresh()->dashboard_hidden_at);
        $this->assertTrue($member->fresh()->active);
        $this->assertSame($member->id, app(EmployeeContext::class)->resolve($employee, $grant['device']->id)->id);
        $this->assertDatabaseHas('employee_devices', ['id' => $grant['device']->id, 'revoked_at' => null]);
        $this->assertDatabaseHas('reports', ['id' => $report->id, 'source_text' => 'Synthetic retained evidence.']);
        $this->get('/tenants/'.$company->id.'/team')->assertInertia(fn (Assert $page) => $page->has('employees', 0));
        $this->get('/tenants/'.$company->id.'/team?visibility=hidden')->assertInertia(fn (Assert $page) => $page->has('employees', 1)->where('employees.0.id', $member->id));
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('people.0.hidden', true)->where('summary.reports', 1)->where('participation.eligible', 0));
        $this->post($path, ['hidden' => false])->assertRedirect();
        $this->assertNull($member->fresh()->dashboard_hidden_at);
        $member->update(['active' => false]);
        $this->post($path, ['hidden' => true])->assertRedirect();
        $this->post($path, ['hidden' => false])->assertRedirect();
        $this->assertFalse($member->fresh()->active);
        $this->assertDatabaseHas('audit_entries', ['tenant_id' => $company->id, 'actor_id' => $owner->id, 'action' => 'employee.dashboard_restored']);
    }

    public function test_company_suspension_requires_separate_platform_identity_mfa_password_and_confirmation(): void
    {
        $service = app(ManageWorkforce::class);
        $owner = User::factory()->create();
        $company = $service->createTenant($owner, 'Synthetic status company');
        $member = $service->addEmployee($owner, $company->id, 'Synthetic person');
        $grant = app(EmployeeActivation::class)->consume(app(EmployeeActivation::class)->issue($owner, $company->id, $member->id));
        $otherOwner = User::factory()->create();
        $other = $service->createTenant($otherOwner, 'Other synthetic company');
        $path = '/platform/companies/'.$company->id.'/status';
        $payload = ['active' => false, 'expected_active' => true, 'confirmed' => true];
        $this->actingAs($owner)->post($path, $payload)->assertForbidden();
        $admin = $this->platform();
        $admin->forceFill(['two_factor_confirmed_at' => null])->save();
        $this->actingAs($admin)->post($path, $payload)->assertRedirect('/settings/security');
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin)->post($path, $payload)->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->post($path, [...$payload, 'confirmed' => false])->assertSessionHasErrors('confirmed');
        $this->post($path, $payload)->assertRedirect();
        $this->assertNotNull($company->fresh()->suspended_at);
        $this->post($path, $payload)->assertStatus(409);
        $this->actingAs($owner)->get('/dashboard')->assertStatus(423);
        $this->get('/tenants/'.$company->id.'/team')->assertStatus(423);
        $this->post('/tenants/'.$company->id.'/employees', ['name' => 'Should not be added'])->assertStatus(423);
        $this->actingAs($otherOwner)->get('/tenants/'.$other->id.'/team')->assertOk();
        $this->actingAs(User::query()->findOrFail($member->user_id))->withCookie('workforce_device', $grant['token'])->withSession(['employee_device_id' => $grant['device']->id])->get('/employee')->assertStatus(423)->assertCookieMissing('workforce_device');
        $this->assertDatabaseHas('employee_devices', ['id' => $grant['device']->id, 'revoked_at' => null]);
        $this->assertTrue($member->fresh()->active);
        // Restore without carrying the employee cookie into the platform session.
        $this->defaultCookies = [];
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])->post($path, ['active' => true, 'expected_active' => false, 'confirmed' => true])->assertRedirect();
        $this->assertNull($company->fresh()->suspended_at);
        $this->actingAs($owner)->get('/dashboard')->assertOk();
        $this->assertSame(1, DB::table('audit_entries')->where('tenant_id', $company->id)->where('action', 'platform.company_suspended')->count());
        $this->assertSame(1, DB::table('audit_entries')->where('tenant_id', $company->id)->where('action', 'platform.company_enabled')->count());
    }

    public function test_suspended_company_cannot_consume_a_previously_issued_invitation_and_resumes_without_rotating_it(): void
    {
        $owner = User::factory()->create();
        $service = app(ManageWorkforce::class);
        $company = $service->createTenant($owner, 'Synthetic invitation company');
        $member = $service->addEmployee($owner, $company->id, 'Synthetic pending person');
        $token = app(EmployeeActivation::class)->issue($owner, $company->id, $member->id);
        $company->update(['suspended_at' => now()]);
        $this->post('/employee/activate', ['token' => $token])->assertStatus(423);
        $this->assertDatabaseHas('employee_invitations', ['membership_id' => $member->id, 'used_at' => null]);
        $this->assertDatabaseCount('employee_devices', 0);
        $company->update(['suspended_at' => null]);
        $this->post('/employee/activate', ['token' => $token])->assertRedirect('/employee');
        $this->assertDatabaseCount('employee_devices', 1);
    }
}
