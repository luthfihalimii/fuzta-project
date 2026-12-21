<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->string('batch_code', 80)->nullable();
            $table->date('expires_on')->nullable();
        });
        Schema::create('stock_lot_entries', function (Blueprint $table): void {
            $table->foreignId('movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('origin_id')->constrained('stock_movements')->restrictOnDelete();
            $table->bigInteger('quantity');
            $table->primary(['movement_id', 'origin_id']);
            $table->index('origin_id');
        });
        Schema::create('production_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('ingredient_id')->constrained();
            $table->string('batch_code', 80);
            $table->integer('output_quantity');
            $table->integer('waste');
            $table->bigInteger('cost')->nullable();
            $table->string('fingerprint');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['branch_id', 'ingredient_id', 'batch_code']);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->jsonb('recipe_quantities')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('recipe_quantities'));
        Schema::dropIfExists('production_runs');
        Schema::dropIfExists('stock_lot_entries');
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn(['batch_code', 'expires_on']));
    }
};
