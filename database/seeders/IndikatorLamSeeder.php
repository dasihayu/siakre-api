<?php

namespace Database\Seeders;

use App\Models\IndikatorLam;
use Illuminate\Database\Seeder;

class IndikatorLamSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $indikators = [
            [
                'kode_indikator' => 'LAM-C1',
                'nama_indikator' => 'Kesesuaian Visi, Misi, Tujuan, dan Strategi Program Studi',
                'deskripsi' => 'Keterkaitan dan keselarasan VMTS perguruan tinggi, UPPS, dan program studi dalam mendukung pencapaian profil lulusan.',
                'standar' => 'C1',
            ],
            [
                'kode_indikator' => 'LAM-C2',
                'nama_indikator' => 'Tata Pamong, Tata Kelola, dan Struktur Organisasi UPPS',
                'deskripsi' => 'Keberadaan dan efektivitas struktur organisasi UPPS serta penjaminan mutu internal.',
                'standar' => 'C2',
            ],
            [
                'kode_indikator' => 'LAM-C3.1',
                'nama_indikator' => 'Kualitas Input dan Rasio Pendaftar Mahasiswa Baru',
                'deskripsi' => 'Keketatan seleksi penerimaan mahasiswa baru berdasarkan rasio jumlah pendaftar terhadap mahasiswa yang diterima.',
                'standar' => 'C3.1',
            ],
            [
                'kode_indikator' => 'LAM-C3.2',
                'nama_indikator' => 'Prestasi Akademik dan Non-Akademik Mahasiswa',
                'deskripsi' => 'Capaian prestasi mahasiswa pada tingkat lokal, regional, nasional, dan internasional yang didukung bukti sahih.',
                'standar' => 'C3.2',
            ],
            [
                'kode_indikator' => 'LAM-C3.3',
                'nama_indikator' => 'Partisipasi dan Layanan Kegiatan Kemahasiswaan',
                'deskripsi' => 'Keaktifan mahasiswa dalam organisasi, lomba, magang, penelitian, pengabdian, dan pengembangan kompetensi.',
                'standar' => 'C3.3',
            ],
            [
                'kode_indikator' => 'LAM-C6.1',
                'nama_indikator' => 'Struktur Kurikulum, Pemetaan CPL, dan Mata Kuliah',
                'deskripsi' => 'Kesesuaian kurikulum berbasis OBE, perumusan CPL, bobot kontribusi mata kuliah, serta distribusi SKS teori dan praktik.',
                'standar' => 'C6.1',
            ],
            [
                'kode_indikator' => 'LAM-C6.2',
                'nama_indikator' => 'Perencanaan Pembelajaran (RPS) dan Evaluasi Hasil Belajar',
                'deskripsi' => 'Ketersediaan RPS mutakhir, keterlaksanaan perkuliahan, serta dokumentasi bukti penilaian mahasiswa.',
                'standar' => 'C6.2',
            ],
            [
                'kode_indikator' => 'LAM-C9.1',
                'nama_indikator' => 'Ketercapaian Capaian Pembelajaran Lulusan (CPL)',
                'deskripsi' => 'Evaluasi ketercapaian setiap CPL berdasarkan nilai mahasiswa tertimbang bobot pemetaan mata kuliah.',
                'standar' => 'C9.1',
            ],
            [
                'kode_indikator' => 'LAM-C9.2',
                'nama_indikator' => 'Kelulusan Tepat Waktu, Masa Tunggu, dan Kesesuaian Bidang Kerja',
                'deskripsi' => 'Tingkat kelulusan tepat waktu, rata-rata IPK lulusan, masa tunggu kerja pertama, dan relevansi pekerjaan lulusan.',
                'standar' => 'C9.2',
            ],
        ];

        foreach ($indikators as $item) {
            IndikatorLam::updateOrCreate(
                ['kode_indikator' => $item['kode_indikator']],
                $item
            );
        }
    }
}
