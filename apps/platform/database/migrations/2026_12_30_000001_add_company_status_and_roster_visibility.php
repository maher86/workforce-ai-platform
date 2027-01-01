<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
        });
        Schema::table('memberships', function (Blueprint $table): void {
            $table->timestamp('dashboard_hidden_at')->nullable();
            $table->index(['tenant_id', 'role', 'dashboard_hidden_at']);
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'role', 'dashboard_hidden_at']);
            $table->dropColumn('dashboard_hidden_at');
        });
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
    }
};
