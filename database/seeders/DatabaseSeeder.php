<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RoleAndPermissionSeeder::class,
            UserSeeder::class,
            PerguruanTinggiSeeder::class,
            UppsSeeder::class,
            ProdiSeeder::class,
            AnggotaUppsSeeder::class,
            KurikulumSeeder::class,
            CplSeeder::class,
            IndikatorLamSeeder::class,
            CplIndikatorSeeder::class,
            MataKuliahSeeder::class,
            RpsSeeder::class,
            MataKuliahCplSeeder::class,
            AngkatanSeeder::class,
            KelasSeeder::class,
            TahunAkademikSeeder::class,
            AngkatanKelasSeeder::class,
            MahasiswaSeeder::class,
            EnrollmentKelasSeeder::class,
            StatusMahasiswaSeeder::class,
            RiwayatStatusMahasiswaSeeder::class,
            KegiatanMahasiswaSeeder::class,
            EvidenceKegiatanMahasiswaSeeder::class,
            JenisPrestasiSeeder::class,
            PrestasiMahasiswaSeeder::class,
            EvidencePrestasiMahasiswaSeeder::class,
            EnrollmentMataKuliahSeeder::class,
            MataKuliahAngkatanKelasSeeder::class,
            NilaiMahasiswaSeeder::class,
            EvidenceIndikatorSeeder::class,
        ]);
    }
}
