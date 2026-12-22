<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform administrators: the people who operate Inventra itself, for DANCHO RESOURCE LTD.
 *
 * Deliberately a separate identity from `users`. A platform administrator belongs to no Business,
 * holds no business role and signs in through their own guard, so nothing a tenant can do to its
 * staff can create, promote or reach one.
 *
 * `mfa_secret` and `mfa_recovery_codes` are written through Laravel's encrypted casts (TEXT holds the
 * ciphertext); the recovery codes are additionally stored only as one-way hashes. There is no remember
 * token: a platform session always ends with the browser session or the idle timeout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_admins', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->text('mfa_secret')->nullable();
            $table->text('mfa_recovery_codes')->nullable();
            $table->timestamp('mfa_confirmed_at')->nullable();
            // The 30-second TOTP window last accepted, so a code cannot be replayed within its window.
            $table->unsignedBigInteger('mfa_last_used_timestep')->nullable();
            $table->unsignedSmallInteger('failed_login_attempts')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admins');
    }
};
