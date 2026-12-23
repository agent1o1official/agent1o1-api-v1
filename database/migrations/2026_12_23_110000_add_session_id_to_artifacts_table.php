<?php

declare(strict_types=1);

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('artifacts', function (Blueprint $table): void {
            $table->foreignUuid('session_id')->nullable()->after('subject_id')->index()->constrained('runtime_sessions')->nullOnDelete();
        });

        // Files made in a chat already name it in their metadata.
        DB::table('artifacts')->whereNotNull('metadata->session_id')->select(['id', 'metadata'])->lazyById(500)->each(function (object $file): void {
            $sessionId = json_decode($file->metadata, true)['session_id'] ?? null;

            if (is_string($sessionId) && DB::table('runtime_sessions')->where('id', $sessionId)->exists()) {
                DB::table('artifacts')->where('id', $file->id)->update(['session_id' => $sessionId]);
            }
        });

        // Files sent with a message are named by it; the first chat a file was sent in is the one it came from.
        DB::table('runtime_messages')->where('role', 'user')->whereNotNull('attachments')->select(['id', 'session_id', 'attachments'])->lazyById(500)->each(function (object $message): void {
            $session = DB::table('runtime_sessions')->where('id', $message->session_id)->first(['workspace_id', 'user_id']);

            DB::table('artifacts')
                ->whereIn('id', json_decode($message->attachments, true) ?? [])
                ->where('workspace_id', $session?->workspace_id)
                ->where(fn (Builder $query) => $query->whereNull('created_by')->orWhere('created_by', $session?->user_id))
                ->whereNull('session_id')
                ->update(['session_id' => $message->session_id]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('artifacts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('session_id');
        });
    }
};
