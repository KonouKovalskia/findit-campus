<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->json('details')->nullable()->after('brand');
            $table->text('description')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('reports')->whereNull('description')->update(['description' => '']);

        Schema::table('reports', function (Blueprint $table) {
            $table->text('description')->nullable(false)->change();
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn('details');
        });
    }
};
