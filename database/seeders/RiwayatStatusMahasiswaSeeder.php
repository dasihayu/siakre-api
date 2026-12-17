<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RiwayatStatusMahasiswaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = DB::table('status_mahasiswa as sm')
            ->join('enrollment_mahasiswa_angkatan_kelas as emak', 'sm.id_enrollment_mahasiswa_angkatan_kelas', '=', 'emak.id')
            ->join('angkatan_kelas as ak', 'emak.angkatan_kelas_id', '=', 'ak.id')
            ->select([
                'emak.id_mahasiswa',
                'sm.id as id_status',
                'ak.tahun_akademik_id as id_tahun_akademik',
                'sm.status',
            ])
            ->get();

        if ($rows->isEmpty()) {
            return;
        }

        DB::table('riwayat_status_mahasiswa')->delete();

        $now = now();
        $records = [];

        foreach ($rows as $row) {
            $keterangan = match ($row->status) {
                'Aktif' => 'Mahasiswa aktif mengikuti perkuliahan pada semester berjalan.',
                'Cuti' => 'Mahasiswa mengambil cuti akademik yang disetujui program studi.',
                'Non-Aktif' => 'Mahasiswa berstatus non-aktif pada semester berjalan.',
                'Lulus' => 'Mahasiswa telah menyelesaikan seluruh beban studi dan dinyatakan lulus.',
                'Drop Out' => 'Mahasiswa diberhentikan / mengundurkan diri dari program studi.',
                default => "Status akademik mahasiswa: {$row->status}.",
            };

            $records[] = [
                'id_mahasiswa' => $row->id_mahasiswa,
                'id_status' => $row->id_status,
                'id_tahun_akademik' => $row->id_tahun_akademik,
                'keterangan' => $keterangan,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($records, 500) as $chunk) {
            DB::table('riwayat_status_mahasiswa')->insert($chunk);
        }
    }
}
