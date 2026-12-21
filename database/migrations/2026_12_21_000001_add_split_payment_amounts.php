<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->bigInteger('qris_amount')->nullable();
        });
        Schema::table('refunds', function (Blueprint $table): void {
            $table->bigInteger('qris_amount')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('qris_amount');
        });
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropColumn('qris_amount');
        });
    }
};
