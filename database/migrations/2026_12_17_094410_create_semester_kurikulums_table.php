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
        Schema::create('semester_kurikulum', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_kurikulum')->constrained('kurikulum')->onDelete('cascade');
            $table->unsignedTinyInteger('nomor_semester');
            $table->string('nama_semester', 100)->nullable();
            $table->timestamps();

            $table->unique(['id_kurikulum', 'nomor_semester'], 'semester_kurikulum_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('semester_kurikulum');
    }
};
