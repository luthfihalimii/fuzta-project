<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('stock_reserved_at')->nullable();
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('stock_balance_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('quantity');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'stock_balance_id']);
            $table->index(['stock_balance_id', 'released_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('stock_reserved_at');
        });
    }
};
