<?php

namespace Database\Seeders;

use App\Models\Cpl;
use App\Models\CplIndikator;
use App\Models\IndikatorLam;
use Illuminate\Database\Seeder;

class CplIndikatorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $cplMap = Cpl::pluck('id', 'kode_cpl');
        $indikatorMap = IndikatorLam::pluck('id', 'kode_indikator');

        if ($cplMap->isEmpty() || $indikatorMap->isEmpty()) {
            return;
        }

        $mappings = [
            'CPL-01' => ['LAM-C1', 'LAM-C6.1', 'LAM-C9.1'],
            'CPL-02' => ['LAM-C3.3', 'LAM-C6.1', 'LAM-C9.1'],
            'CPL-03' => ['LAM-C6.1', 'LAM-C6.2', 'LAM-C9.1'],
            'CPL-04' => ['LAM-C6.1', 'LAM-C6.2', 'LAM-C9.1'],
            'CPL-05' => ['LAM-C3.2', 'LAM-C6.2', 'LAM-C9.1'],
            'CPL-06' => ['LAM-C3.2', 'LAM-C6.2', 'LAM-C9.1', 'LAM-C9.2'],
            'CPL-07' => ['LAM-C3.2', 'LAM-C6.2', 'LAM-C9.1', 'LAM-C9.2'],
            'CPL-08' => ['LAM-C6.2', 'LAM-C9.1', 'LAM-C9.2'],
        ];

        foreach ($mappings as $kodeCpl => $kodeIndikators) {
            $cplId = $cplMap->get($kodeCpl);
            if (! $cplId) {
                continue;
            }

            foreach ($kodeIndikators as $kodeIndikator) {
                $indikatorId = $indikatorMap->get($kodeIndikator);
                if (! $indikatorId) {
                    continue;
                }

                CplIndikator::firstOrCreate([
                    'id_cpl' => $cplId,
                    'id_indikator_lam' => $indikatorId,
                ]);
            }
        }
    }
}
