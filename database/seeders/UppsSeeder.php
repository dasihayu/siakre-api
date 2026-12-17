<?php

namespace Database\Seeders;

use App\Models\PerguruanTinggi;
use App\Models\Prodi;
use App\Models\Upps;
use Illuminate\Database\Seeder;

class UppsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $pt = PerguruanTinggi::where('kode_pt', 'PT001')->first() ?? PerguruanTinggi::first();
        if (! $pt) {
            return;
        }

        $upps = Upps::updateOrCreate(
            ['kode_upps' => 'UPPS01'],
            [
                'id_pt' => $pt->id,
                'kode_upps' => 'UPPS01',
                'nama_upps' => 'UPPS TRK',
                'pimpinan_upps' => 'Dr. Amin Suharjono, S.T., M.T.',
                'jenis' => 'Jurusan',
            ]
        );

        // Hubungkan prodi ke UPPS melalui id_upps jika prodi sudah tersedia
        $prodi = Prodi::where('kode_prodi', 'PR01')->first();
        if ($prodi && ! $prodi->id_upps) {
            $prodi->update(['id_upps' => $upps->id]);
        }
    }
}
