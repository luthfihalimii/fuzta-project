<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->uuid('doku_request_id')->nullable();
            $table->timestamp('doku_requested_at')->nullable();
            $table->timestamp('doku_claim_until')->nullable();
            $table->unsignedInteger('doku_due_minutes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['doku_request_id', 'doku_requested_at', 'doku_claim_until', 'doku_due_minutes']);
        });
    }
};
