<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->boolean('video_tracking_enabled')->default(false);
            $table->unsignedInteger('video_tracking_epoch')->default(0);
        });
        Schema::create('video_tracking_settings', function (Blueprint $table): void {
            $table->unsignedInteger('id')->primary();
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('epoch')->default(0);
        });
        DB::table('video_tracking_settings')->insert(['id' => 1, 'enabled' => true, 'epoch' => 0]);
        Schema::create('video_tracking_setting_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('enabled');
            $table->timestamp('created_at');
        });
        Schema::create('video_tracking_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('report_id');
            $table->unsignedBigInteger('media_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('source_version');
            $table->unsignedInteger('tenant_epoch');
            $table->unsignedInteger('platform_epoch');
            $table->uuid('request_key');
            $table->string('request_hash', 64);
            $table->string('kind', 12);
            $table->string('status', 16)->default('queued');
            $table->jsonb('options');
            $table->jsonb('result')->nullable();
            $table->unsignedBigInteger('bytes')->default(393216);
            $table->string('failure_code')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'request_key']);
            $table->index(['tenant_id', 'report_id', 'media_id', 'source_version', 'id'], 'tracking_source_lookup');
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->foreign(['media_id', 'tenant_id', 'report_id'], 'tracking_media_owner')->references(['id', 'tenant_id', 'report_id'])->on('report_media')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE video_tracking_runs ADD CONSTRAINT tracking_state CHECK (status IN ('queued','running','completed','failed','cancelled'))");
        DB::statement("ALTER TABLE video_tracking_runs ADD CONSTRAINT tracking_kind CHECK (kind IN ('hands','object'))");
        DB::statement('ALTER TABLE video_tracking_runs ADD CONSTRAINT tracking_payload_budget CHECK (bytes >= 0 AND bytes <= 393216)');
    }

    public function down(): void
    {
        if (DB::table('video_tracking_runs')->exists()) {
            throw new RuntimeException('Use the dashboard switch to disable tracking; retain historical results.');
        }
        Schema::dropIfExists('video_tracking_runs');
        Schema::dropIfExists('video_tracking_setting_changes');
        Schema::dropIfExists('video_tracking_settings');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['video_tracking_enabled', 'video_tracking_epoch']));
    }
};
