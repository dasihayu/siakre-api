<?php

namespace Database\Seeders;

use App\Models\EvidenceIndikator;
use App\Models\IndikatorLam;
use App\Models\KegiatanMahasiswa;
use App\Models\NilaiMahasiswa;
use App\Models\PrestasiMahasiswa;
use Illuminate\Database\Seeder;

class EvidenceIndikatorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $indikatorMap = IndikatorLam::pluck('id', 'kode_indikator');

        if ($indikatorMap->isEmpty()) {
            return;
        }

        // Bersihkan mapping lama untuk nilai_mahasiswa karena ID nilai dibuat ulang saat NilaiMahasiswaSeeder dijalankan
        EvidenceIndikator::where('tipe_sumber', 'nilai_mahasiswa')->delete();

        $indikatorPembelajaran = $indikatorMap->get('LAM-C6.2');
        $indikatorCpl = $indikatorMap->get('LAM-C9.1');
        $indikatorPrestasi = $indikatorMap->get('LAM-C3.2');
        $indikatorKegiatan = $indikatorMap->get('LAM-C3.3');

        // 1. Mapping sampel bukti nilai mahasiswa ke LAM-C6.2 & LAM-C9.1
        if ($indikatorPembelajaran || $indikatorCpl) {
            $sampleNilai = NilaiMahasiswa::orderByDesc('nilai_angka')
                ->limit(15)
                ->get(['id']);

            foreach ($sampleNilai as $index => $nilai) {
                if ($indikatorPembelajaran) {
                    EvidenceIndikator::firstOrCreate([
                        'tipe_sumber' => 'nilai_mahasiswa',
                        'id_sumber' => $nilai->id,
                        'id_indikator_lam' => $indikatorPembelajaran,
                    ]);
                }

                if ($indikatorCpl && $index < 10) {
                    EvidenceIndikator::firstOrCreate([
                        'tipe_sumber' => 'nilai_mahasiswa',
                        'id_sumber' => $nilai->id,
                        'id_indikator_lam' => $indikatorCpl,
                    ]);
                }
            }
        }

        // 2. Mapping seluruh prestasi mahasiswa ke LAM-C3.2
        if ($indikatorPrestasi) {
            foreach (PrestasiMahasiswa::all(['id']) as $prestasi) {
                EvidenceIndikator::firstOrCreate([
                    'tipe_sumber' => 'prestasi_mahasiswa',
                    'id_sumber' => $prestasi->id,
                    'id_indikator_lam' => $indikatorPrestasi,
                ]);
            }
        }

        // 3. Mapping seluruh kegiatan mahasiswa ke LAM-C3.3
        if ($indikatorKegiatan) {
            foreach (KegiatanMahasiswa::all(['id']) as $kegiatan) {
                EvidenceIndikator::firstOrCreate([
                    'tipe_sumber' => 'kegiatan_mahasiswa',
                    'id_sumber' => $kegiatan->id,
                    'id_indikator_lam' => $indikatorKegiatan,
                ]);
            }
        }
    }
}
