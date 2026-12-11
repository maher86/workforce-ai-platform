<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE reports DROP CONSTRAINT report_analysis_mode');
        DB::statement("ALTER TABLE reports ADD CONSTRAINT report_analysis_mode CHECK (analysis_mode IN ('text', 'full', 'video'))");
        Schema::table('report_media', fn (Blueprint $table) => $table->unique(['id', 'tenant_id', 'report_id'], 'report_media_video_owner'));
        Schema::create('report_video_assets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('report_id');
            $table->unsignedBigInteger('media_id');
            $table->string('kind');
            $table->string('path');
            $table->string('mime');
            $table->unsignedBigInteger('bytes');
            $table->decimal('offset_seconds', 8, 3)->default(0);
            $table->timestamps();
            $table->unique(['media_id', 'kind']);
            $table->index(['tenant_id', 'report_id']);
            $table->foreign(['media_id', 'tenant_id', 'report_id'], 'report_video_asset_owner')->references(['id', 'tenant_id', 'report_id'])->on('report_media')->cascadeOnDelete();
        });
        Schema::table('report_source_changes', function (Blueprint $table): void {
            $table->string('analysis_mode')->nullable();
            $table->string('reporting_domain')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('reports')->where('analysis_mode', 'video')->exists() || DB::table('report_media')->where('kind', 'video')->exists()) {
            throw new RuntimeException('Video reports exist; preserve evidence and plan migration before rollback.');
        }
        Schema::dropIfExists('report_video_assets');
        Schema::table('report_media', fn (Blueprint $table) => $table->dropUnique('report_media_video_owner'));
        Schema::table('report_source_changes', fn (Blueprint $table) => $table->dropColumn(['analysis_mode', 'reporting_domain']));
        DB::statement('ALTER TABLE reports DROP CONSTRAINT report_analysis_mode');
        DB::statement("ALTER TABLE reports ADD CONSTRAINT report_analysis_mode CHECK (analysis_mode IN ('text', 'full'))");
    }
};
