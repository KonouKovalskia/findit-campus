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
            $table->enum('status', ['open', 'in_claim', 'resolved', 'closed', 'expired'])->default('open')->change();
        });
    }

    public function down(): void
    {
        DB::table('reports')->where('status', 'expired')->update(['status' => 'closed']);

        Schema::table('reports', function (Blueprint $table) {
            $table->enum('status', ['open', 'in_claim', 'resolved', 'closed'])->default('open')->change();
        });
    }
};
