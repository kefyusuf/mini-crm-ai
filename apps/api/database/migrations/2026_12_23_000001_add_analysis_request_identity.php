<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_analyses', function (Blueprint $table): void {
            $table->uuid('request_key')->nullable();
            $table->json('provenance')->nullable();
            $table->unique(['requested_by', 'ticket_id', 'request_key'], 'analysis_request_identity');
        });
    }

    public function down(): void
    {
        Schema::table('ai_analyses', function (Blueprint $table): void {
            $table->dropUnique('analysis_request_identity');
            $table->dropColumn(['request_key', 'provenance']);
        });
    }
};
