<?php

namespace Database\Seeders;

use App\Models\EvidenceKegiatanMahasiswa;
use App\Models\KegiatanMahasiswa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class EvidenceKegiatanMahasiswaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $kegiatans = KegiatanMahasiswa::all();

        foreach ($kegiatans as $kegiatan) {
            $slug = Str::slug($kegiatan->nama_kegiatan, '-');

            EvidenceKegiatanMahasiswa::updateOrCreate(
                [
                    'id_kegiatan' => $kegiatan->id,
                    'jenis_evidence' => 'Sertifikat',
                ],
                [
                    'url' => "https://storage.polines.ac.id/kegiatan/{$slug}-sertifikat.pdf",
                    'judul' => "Sertifikat {$kegiatan->nama_kegiatan}",
                ]
            );

            $secondaryType = in_array($kegiatan->jenis_kegiatan, ['Magang', 'Penelitian', 'Pengabdian'], true)
                ? 'Surat Tugas'
                : 'Foto Kegiatan';

            EvidenceKegiatanMahasiswa::updateOrCreate(
                [
                    'id_kegiatan' => $kegiatan->id,
                    'jenis_evidence' => $secondaryType,
                ],
                [
                    'url' => "https://kemahasiswaan.polines.ac.id/kegiatan/dokumentasi/{$slug}",
                    'judul' => "{$secondaryType} {$kegiatan->nama_kegiatan}",
                ]
            );
        }
    }
}
