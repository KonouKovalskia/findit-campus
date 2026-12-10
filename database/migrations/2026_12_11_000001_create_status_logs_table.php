<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_logs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->unsignedBigInteger('ref_id');
            $table->string('from', 20)->nullable();
            $table->string('to', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['kind', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_logs');
    }
};
