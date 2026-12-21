<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('purchase_id')->nullable()->constrained();
            $table->foreignId('purchase_item_id')->nullable()->constrained();
            $table->foreignId('cash_movement_id')->nullable()->unique()->constrained();
            $table->string('kind', 24);
            $table->string('reference', 100);
            $table->string('category', 80)->nullable();
            $table->text('note')->nullable();
            $table->date('posted_on');
            $table->date('due_on')->nullable();
            $table->bigInteger('quantity')->nullable();
            $table->bigInteger('amount');
            $table->string('photo')->nullable();
            $table->string('fingerprint');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['branch_id', 'kind', 'reference']);
            $table->index(['branch_id', 'posted_on']);
            $table->index('purchase_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_entries');
    }
};
