<?php

namespace Database\Seeders;

use App\Models\MataKuliah;
use App\Models\Rps;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RpsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $mataKuliahs = MataKuliah::orderBy('kode_mata_kuliah')->get();

        if ($mataKuliahs->isEmpty()) {
            return;
        }

        foreach ($mataKuliahs as $index => $mk) {
            $slug = Str::slug($mk->kode_mata_kuliah, '-');

            // Versi aktif untuk setiap mata kuliah
            Rps::updateOrCreate(
                [
                    'id_mata_kuliah' => $mk->id,
                    'versi' => '2.0',
                ],
                [
                    'tahun_berlaku' => 2026,
                    'dokumen_url' => "https://siakre.polines.ac.id/dokumen/rps/{$slug}-v2.pdf",
                    'status' => 'Aktif',
                ]
            );

            // Riwayat versi arsip untuk sebagian mata kuliah
            if ($index % 2 === 0) {
                Rps::updateOrCreate(
                    [
                        'id_mata_kuliah' => $mk->id,
                        'versi' => '1.0',
                    ],
                    [
                        'tahun_berlaku' => 2022,
                        'dokumen_url' => "https://siakre.polines.ac.id/dokumen/rps/{$slug}-v1.pdf",
                        'status' => 'Arsip',
                    ]
                );
            }

            // Draft revisi untuk beberapa mata kuliah tingkat akhir
            if (($mk->semester ?? 0) >= 7) {
                Rps::updateOrCreate(
                    [
                        'id_mata_kuliah' => $mk->id,
                        'versi' => '2.1-draft',
                    ],
                    [
                        'tahun_berlaku' => 2027,
                        'dokumen_url' => "https://siakre.polines.ac.id/dokumen/rps/{$slug}-v2-1-draft.pdf",
                        'status' => 'Draft',
                    ]
                );
            }
        }
    }
}
