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
        Schema::table('data_mahasiswa', function (Blueprint $table) {
            $table->boolean('sudah_bekerja')->nullable()->after('tempat_kerja')->comment('Apakah lulusan sudah bekerja');
            $table->boolean('sesuai_bidang')->nullable()->after('sudah_bekerja')->comment('Apakah pekerjaan sesuai bidang studi');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('data_mahasiswa', function (Blueprint $table) {
            $table->dropColumn(['sudah_bekerja', 'sesuai_bidang']);
        });
    }
};
