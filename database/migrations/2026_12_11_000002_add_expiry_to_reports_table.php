<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('status');
            $table->timestamp('extended_at')->nullable()->after('expires_at');
        });

        DB::table('reports')->orderBy('id')->each(function ($report) {
            DB::table('reports')->where('id', $report->id)->update([
                'expires_at' => max(Carbon::parse($report->created_at)->addDays(30), now()->addDays(7)),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropColumn(['expires_at', 'extended_at']);
        });
    }
};
