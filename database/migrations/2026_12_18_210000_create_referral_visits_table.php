<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('referral_visits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('referral_code_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_id', 64)->nullable();
            $table->string('landing_url', 500)->nullable();
            $table->string('referrer_url', 500)->nullable();
            $table->string('utm_source', 120)->nullable();
            $table->string('utm_medium', 120)->nullable();
            $table->string('utm_campaign', 120)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->foreignUuid('claimed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['referral_code_id', 'visitor_id']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('referral_visits');
    }
};
