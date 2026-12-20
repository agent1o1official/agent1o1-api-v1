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
        Schema::table('referral_codes', function (Blueprint $table): void {
            $table->foreignUuid('program_id')->nullable()->constrained('referral_programs')->nullOnDelete();
            $table->unsignedInteger('max_uses')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->decimal('rule_multiplier', 6, 2)->default(1);
            $table->timestamp('custom_code_set_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('referral_codes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('program_id');
            $table->dropColumn(['max_uses', 'expires_at', 'rule_multiplier', 'custom_code_set_at']);
        });
    }
};
