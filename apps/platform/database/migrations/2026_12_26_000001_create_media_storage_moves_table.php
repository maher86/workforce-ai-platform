<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_storage_moves', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('entity_type', 32);
            $table->unsignedBigInteger('entity_id');
            $table->string('local_path', 512);
            $table->string('remote_path', 512);
            $table->unsignedBigInteger('bytes');
            $table->string('sha256', 64);
            $table->timestampTz('activated_at')->nullable();
            $table->unique(['tenant_id', 'entity_type', 'entity_id', 'local_path'], 'media_storage_move_source');
            $table->index(['tenant_id', 'local_path'], 'media_storage_move_local_lookup');
        });
        DB::statement('ALTER TABLE report_media DROP CONSTRAINT report_media_path_owner');
        DB::statement("ALTER TABLE report_media ADD CONSTRAINT report_media_path_owner CHECK (
            path LIKE tenant_id::text || '/' || report_id::text || '/%'
            OR (path ~ '^s3:[a-zA-Z0-9_-]{1,64}/' AND split_part(path, '/', 2) = tenant_id::text AND split_part(path, '/', 3) = report_id::text AND split_part(path, '/', 4) <> '')
        )");
        DB::statement('ALTER TABLE memberships DROP CONSTRAINT membership_photo_path');
        DB::statement("ALTER TABLE memberships ADD CONSTRAINT membership_photo_path CHECK (
            profile_photo_path IS NULL OR profile_photo_path LIKE 'profiles/' || tenant_id::text || '/' || id::text || '/%'
            OR (profile_photo_path ~ '^s3:[a-zA-Z0-9_-]{1,64}/profiles/' AND split_part(profile_photo_path, '/', 3) = tenant_id::text AND split_part(profile_photo_path, '/', 4) = id::text AND split_part(profile_photo_path, '/', 5) <> '')
        )");
    }

    public function down(): void
    {
        // Removing this ledger would discard rollback provenance and local retention pins.
        if (DB::table('media_storage_moves')->exists()) {
            throw new RuntimeException('Restore local references before removing the media migration ledger.');
        }
        if (DB::table('report_media')->where('path', 'like', 's3:%')->exists() || DB::table('report_video_assets')->where('path', 'like', 's3:%')->exists() || DB::table('memberships')->where('profile_photo_path', 'like', 's3:%')->exists()) {
            throw new RuntimeException('Remote media still require this application/schema version.');
        }
        DB::statement('ALTER TABLE report_media DROP CONSTRAINT report_media_path_owner');
        DB::statement("ALTER TABLE report_media ADD CONSTRAINT report_media_path_owner CHECK (path LIKE tenant_id::text || '/' || report_id::text || '/%')");
        DB::statement('ALTER TABLE memberships DROP CONSTRAINT membership_photo_path');
        DB::statement("ALTER TABLE memberships ADD CONSTRAINT membership_photo_path CHECK (profile_photo_path IS NULL OR profile_photo_path LIKE 'profiles/' || tenant_id::text || '/' || id::text || '/%')");
        Schema::dropIfExists('media_storage_moves');
    }
};
