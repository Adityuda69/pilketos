<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('pilketos', function(Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('nomor')->unique();
            $table->string('nama_ketos');
            $table->string('kelas_ketos');
            $table->string('nama_waketos');
            $table->string('kelas_waketos');
            $table->string('visi');
            $table->string('misi');
            $table->string('foto_ketos')->nullable();
            $table->string('foto_waketos')->nullable();
            $table->unsignedInteger('total_vote')->default(0);
            $table->timestamps();
        });

        Schema::create('pilketos_kode', function(Blueprint $table) {
            $table->id();
            $table->string('kode', 32)->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pilketos_kode');
        Schema::dropIfExists('pilketos');
    }
};
