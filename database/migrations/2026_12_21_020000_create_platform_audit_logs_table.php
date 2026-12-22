<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's own audit trail: what platform administrators did, and every attempt to sign in to
 * the platform portal.
 *
 * Separate from the tenant `audit_logs`, which stays the single business audit system: these rows
 * belong to no Business, their actor is a platform administrator rather than a staff account, and
 * they are kept indefinitely rather than on the security-event retention window. Append-only through
 * the application; nothing here is ever updated or deleted.
 *
 * The actor key is nullable for attempts that match no administrator, and its name and email are
 * snapshotted so attribution survives a later rename. The foreign key restricts deletion so an
 * administrator with history cannot be removed out from under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_admin_id')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('actor_email')->nullable();
            $table->string('action', 64);
            $table->string('target_type', 64)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('target_label')->nullable();
            $table->json('changes')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['created_at', 'id'], 'platform_audit_logs_listing_index');
            $table->index(['action', 'created_at'], 'platform_audit_logs_action_index');
            $table->index(['platform_admin_id', 'created_at'], 'platform_audit_logs_actor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
    }
};
