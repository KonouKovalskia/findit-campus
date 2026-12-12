<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->boolean('auto_rejected')->default(false)->after('admin_note');
        });

        DB::table('claims')
            ->where('status', 'rejected')
            ->where('admin_note', 'Barang ini sudah disetujui penemu untuk pengklaim lain.')
            ->update(['auto_rejected' => true]);
    }

    public function down(): void
    {
        Schema::table('claims', function (Blueprint $table) {
            $table->dropColumn('auto_rejected');
        });
    }
};
