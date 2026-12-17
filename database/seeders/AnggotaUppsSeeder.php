<?php

namespace Database\Seeders;

use App\Models\AnggotaUpps;
use App\Models\Upps;
use Illuminate\Database\Seeder;

class AnggotaUppsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $upps = Upps::where('kode_upps', 'UPPS01')->first() ?? Upps::first();

        if (! $upps) {
            return;
        }

        $anggota = [
            [
                'nama' => 'Dr. Amin Suharjono, S.T., M.T.',
                'jabatan' => 'Ketua Jurusan Teknik Elektro',
                'parent_nama' => null,
                'urutan_tampil' => 1,
                'periode_mulai' => '2022-01-01',
                'periode_selesai' => '2026-12-31',
            ],
            [
                'nama' => 'Kuwat Santoso, S.T., M.Kom.',
                'jabatan' => 'Sekretaris Jurusan Teknik Elektro',
                'parent_nama' => 'Dr. Amin Suharjono, S.T., M.T.',
                'urutan_tampil' => 2,
                'periode_mulai' => '2022-01-01',
                'periode_selesai' => '2026-12-31',
            ],
            [
                'nama' => 'Helmy, S.T., M.T.',
                'jabatan' => 'Koordinator Program Studi Teknologi Rekayasa Komputer',
                'parent_nama' => 'Dr. Amin Suharjono, S.T., M.T.',
                'urutan_tampil' => 3,
                'periode_mulai' => '2022-01-01',
                'periode_selesai' => '2026-12-31',
            ],
            [
                'nama' => 'Bambang Supriyanto, S.T., M.T.',
                'jabatan' => 'Ketua Unit Penjaminan Mutu UPPS TRK',
                'parent_nama' => 'Dr. Amin Suharjono, S.T., M.T.',
                'urutan_tampil' => 4,
                'periode_mulai' => '2022-01-01',
                'periode_selesai' => '2026-12-31',
            ],
            [
                'nama' => 'Agus Rochadi, S.T., M.T.',
                'jabatan' => 'Kepala Laboratorium Komputer dan Jaringan',
                'parent_nama' => 'Helmy, S.T., M.T.',
                'urutan_tampil' => 5,
                'periode_mulai' => '2023-01-01',
                'periode_selesai' => '2027-12-31',
            ],
            [
                'nama' => 'Mardiyono, S.Kom., M.Sc., Ph.D.',
                'jabatan' => 'Kepala Laboratorium Sistem Cerdas dan Rekayasa Perangkat Lunak',
                'parent_nama' => 'Helmy, S.T., M.T.',
                'urutan_tampil' => 6,
                'periode_mulai' => '2023-01-01',
                'periode_selesai' => '2027-12-31',
            ],
        ];

        $savedByName = [];

        foreach ($anggota as $item) {
            $parentId = $item['parent_nama'] !== null
                ? ($savedByName[$item['parent_nama']] ?? null)
                : null;

            $record = AnggotaUpps::updateOrCreate(
                [
                    'id_upps' => $upps->id,
                    'nama' => $item['nama'],
                ],
                [
                    'id_upps' => $upps->id,
                    'nama' => $item['nama'],
                    'jabatan' => $item['jabatan'],
                    'parent_id' => $parentId,
                    'urutan_tampil' => $item['urutan_tampil'],
                    'periode_mulai' => $item['periode_mulai'],
                    'periode_selesai' => $item['periode_selesai'],
                ]
            );

            $savedByName[$item['nama']] = $record->id;
        }
    }
}
