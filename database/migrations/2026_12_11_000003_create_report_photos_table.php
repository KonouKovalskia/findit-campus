<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('thumb');
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });

        DB::table('reports')->whereNotNull('photo')->orderBy('id')->each(function ($report) {
            DB::table('report_photos')->insert([
                'report_id' => $report->id,
                'path' => $report->photo,
                'thumb' => $report->photo_thumb ?? $report->photo,
                'position' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_photos');
    }
};
