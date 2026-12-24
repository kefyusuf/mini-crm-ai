<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_analyses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();

            // Nullable unique key: one active record per ticket, with as many
            // historical (NULL) terminal records as needed. Works in both
            // PostgreSQL and SQLite; do not replace with application-only checks.
            $table->unsignedBigInteger('active_ticket_id')->nullable()->unique();
            $table->string('status', 16)->default('pending');
            $table->text('summary')->nullable();
            $table->string('suggested_category', 32)->nullable();
            $table->string('suggested_priority', 10)->nullable();
            $table->string('error_code', 40)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['ticket_id', 'id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_analyses');
    }
};
