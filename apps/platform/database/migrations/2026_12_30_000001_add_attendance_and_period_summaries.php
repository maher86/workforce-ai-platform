<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_work_schedules', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('days');
            $table->string('starts_at', 5);
            $table->string('ends_at', 5);
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->timestamps();
        });
        Schema::create('attendance_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id');
            $table->date('work_date');
            $table->uuid('request_key');
            $table->timestamp('clocked_in_at');
            $table->timestamp('clocked_out_at')->nullable();
            $table->jsonb('schedule_snapshot');
            $table->unsignedInteger('late_minutes')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships');
            $table->unique(['tenant_id', 'membership_id', 'request_key']);
            $table->index(['tenant_id', 'membership_id', 'work_date']);
        });
        DB::statement('CREATE UNIQUE INDEX attendance_one_open ON attendance_sessions (tenant_id, membership_id) WHERE clocked_out_at IS NULL');
        DB::statement('ALTER TABLE attendance_sessions ADD CONSTRAINT attendance_order CHECK (clocked_out_at IS NULL OR clocked_out_at >= clocked_in_at)');
        Schema::create('attendance_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('actor_id')->constrained('users');
            $table->text('payload');
            $table->timestamp('created_at');
        });
        Schema::create('employee_phone_claims', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 16);
            $table->unsignedBigInteger('membership_id')->nullable();
            $table->primary(['tenant_id', 'phone']);
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships');
        });
        // Existing duplicates remain untouched and reserve their number until resolved.
        DB::statement("INSERT INTO employee_phone_claims (tenant_id, phone, membership_id) SELECT tenant_id, phone, CASE WHEN COUNT(*) = 1 THEN MIN(id) ELSE NULL END FROM memberships WHERE role = 'employee' AND phone IS NOT NULL GROUP BY tenant_id, phone");
        DB::statement("CREATE INDEX employee_phone_lookup ON memberships (tenant_id, phone) WHERE role = 'employee' AND phone IS NOT NULL");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION enforce_employee_phone_claim() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.role <> 'employee' OR NEW.phone IS NULL THEN RETURN NEW; END IF;
    IF TG_OP = 'UPDATE' THEN
        IF NEW.phone IS NOT DISTINCT FROM OLD.phone AND NEW.tenant_id = OLD.tenant_id AND NEW.role = OLD.role THEN RETURN NEW; END IF;
    END IF;
    PERFORM id FROM tenants WHERE id = NEW.tenant_id FOR UPDATE;
    IF NEW.phone !~ '^\+[1-9][0-9]{6,14}$' THEN
        RAISE EXCEPTION 'employee_phone_format' USING ERRCODE = '23514';
    END IF;
    IF EXISTS (SELECT 1 FROM memberships WHERE tenant_id = NEW.tenant_id AND role = 'employee' AND phone = NEW.phone AND id <> NEW.id) THEN
        RAISE EXCEPTION 'employee_phone_company_unique' USING ERRCODE = '23505', CONSTRAINT = 'employee_phone_company_unique';
    END IF;
    INSERT INTO employee_phone_claims (tenant_id, phone, membership_id) VALUES (NEW.tenant_id, NEW.phone, NEW.id)
        ON CONFLICT (tenant_id, phone) DO UPDATE SET membership_id = EXCLUDED.membership_id
        WHERE employee_phone_claims.membership_id = EXCLUDED.membership_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'employee_phone_company_unique' USING ERRCODE = '23505', CONSTRAINT = 'employee_phone_company_unique';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER employee_phone_guard AFTER INSERT OR UPDATE OF phone, tenant_id, role ON memberships FOR EACH ROW EXECUTE FUNCTION enforce_employee_phone_claim();
SQL);
        Schema::create('employee_period_summaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('membership_id');
            $table->foreignId('requested_by')->constrained('users');
            $table->string('period', 5);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('source_hash', 64);
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('generation_attempts')->default(0);
            $table->text('snapshot');
            $table->text('result')->nullable();
            $table->string('storage_path')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->string('failure_code', 40)->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships');
            $table->unique(['tenant_id', 'membership_id', 'period', 'period_start', 'source_hash'], 'employee_summary_snapshot_unique');
        });
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS employee_phone_guard ON memberships');
        DB::statement('DROP FUNCTION IF EXISTS enforce_employee_phone_claim()');
        DB::statement('DROP INDEX IF EXISTS employee_phone_lookup');
        Schema::dropIfExists('employee_period_summaries');
        Schema::dropIfExists('employee_phone_claims');
        Schema::dropIfExists('attendance_revisions');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('company_work_schedules');
    }
};
