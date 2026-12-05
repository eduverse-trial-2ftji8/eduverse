<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('slug', 80)->unique();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('active')->index(); // active|suspended|pending
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('timezone', 60)->default('Africa/Cairo');
            $table->string('currency', 3)->default('EGP');
            $table->string('custom_domain')->nullable()->unique();
            $table->timestamp('custom_domain_verified_at')->nullable();
            $table->jsonb('settings')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('host')->unique();
            $table->string('type', 20)->default('subdomain'); // subdomain|path|custom
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_branding', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('logo_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->string('primary_color', 9)->default('#2563eb');
            $table->string('secondary_color', 9)->default('#0f172a');
            $table->text('bio')->nullable();
            $table->jsonb('socials')->nullable();
            $table->jsonb('seo')->nullable();
            $table->jsonb('navigation')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7); // YYYY-MM
            $table->unsignedInteger('students_count')->default(0);
            $table->unsignedBigInteger('storage_bytes')->default(0);
            $table->unsignedInteger('video_minutes')->default(0);
            $table->unsignedBigInteger('ai_tokens')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'period']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('role', 60);
            $table->string('token', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('tenant_usage');
        Schema::dropIfExists('tenant_branding');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
    }
};
