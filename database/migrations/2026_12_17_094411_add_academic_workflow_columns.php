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
        Schema::table('mata_kuliah', function (Blueprint $table) {
            $table->foreignId('semester_kurikulum_id')
                ->nullable()
                ->after('id_kurikulum')
                ->constrained('semester_kurikulum')
                ->nullOnDelete();

            $table->dropUnique('mata_kuliah_kode_mata_kuliah_unique');
            $table->unique(['id_kurikulum', 'kode_mata_kuliah'], 'mata_kuliah_kurikulum_kode_unique');
        });

        Schema::table('angkatan', function (Blueprint $table) {
            $table->foreignId('id_kurikulum')
                ->nullable()
                ->after('angkatan')
                ->constrained('kurikulum')
                ->nullOnDelete();
        });

        Schema::table('angkatan_kelas', function (Blueprint $table) {
            $table->foreignId('id_kurikulum')
                ->nullable()
                ->after('tahun_akademik_id')
                ->constrained('kurikulum')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('angkatan_kelas', function (Blueprint $table) {
            $table->dropForeign(['id_kurikulum']);
            $table->dropColumn('id_kurikulum');
        });

        Schema::table('angkatan', function (Blueprint $table) {
            $table->dropForeign(['id_kurikulum']);
            $table->dropColumn('id_kurikulum');
        });

        Schema::table('mata_kuliah', function (Blueprint $table) {
            $table->dropUnique('mata_kuliah_kurikulum_kode_unique');
            $table->unique('kode_mata_kuliah', 'mata_kuliah_kode_mata_kuliah_unique');
            $table->dropForeign(['semester_kurikulum_id']);
            $table->dropColumn('semester_kurikulum_id');
        });
    }
};
