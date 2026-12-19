<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('order_id')->constrained();
            $table->string('kind', 32);
            $table->timestampTz('created_at');
            $table->timestampTz('read_at')->nullable();
            $table->unique(['order_id', 'kind']);
            $table->index(['customer_id', 'id']);
        });
        Schema::table('customer_devices', function (Blueprint $table) {
            $table->foreignId('customer_token_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_token_id');
        });
        Schema::dropIfExists('customer_alerts');
    }
};
