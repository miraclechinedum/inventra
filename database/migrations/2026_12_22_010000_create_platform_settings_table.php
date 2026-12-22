<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-wide settings managed from the Super Admin portal.
 *
 * Platform data, not tenant data: there is no business_id. Each row is one allowlisted setting,
 * named by a stable key that App\Platform\PlatformSettings defines; a missing row means the
 * setting's documented default. Secrets, credentials and environment configuration never live here.
 * The last platform administrator to change a value is kept, and the foreign key restricts deletion
 * so that attribution cannot disappear.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('platform_admins')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
