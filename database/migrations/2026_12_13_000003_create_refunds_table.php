<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('reference', 120);
            $table->string('reason', 500);
            $table->timestamp('refunded_at');
            $table->timestamps();
            $table->unique(['payment_id', 'reference']);
            $table->index('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
