<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['PF-01' => 'Pusat', 'PF-02' => 'Cabang 2'] as $code => $suffix) {
            DB::table('branches')
                ->where('code', $code)
                ->where('name', "Pizza Fruzta $suffix")
                ->update(['name' => "Pizza Fuzta $suffix"]);
        }
    }

    public function down(): void
    {
        // A corrected name may already have been set manually before this migration.
    }
};
