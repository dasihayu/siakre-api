<?php

namespace Database\Seeders;

use App\Models\EnrollmentKelas;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class NilaiMahasiswaSeeder extends Seeder
{
    /**
     * Semester kurikulum maksimal yang SUDAH memiliki nilai untuk setiap angkatan
     * pada posisi saat ini (Tahun Akademik aktif: 2026/2027 Ganjil):
     * - Angkatan 2026 (Tingkat 1 Semester 1): 0 (belum ada nilai)
     * - Angkatan 2025 (Tingkat 2 Semester 1): 2 (hanya Tingkat 1 Sem 1 & Tingkat 1 Sem 2)
     * - Angkatan 2024 (Tingkat 3 Semester 1): 4 (Tingkat 1 Sem 1-2 & Tingkat 2 Sem 1-2)
     * - Angkatan 2023 (Tingkat 4 Semester 1): 6 (Tingkat 1 Sem 1-2, Tingkat 2 Sem 1-2, Tingkat 3 Sem 1-2)
     * - Angkatan 2019..2022 (Alumni): 8 (seluruh semester telah selesai)
     *
     * @return array<int, int>
     */
    public static function getMaxGradedSemesterByAngkatan(): array
    {
        return [
            2026 => 0,
            2025 => 2,
            2024 => 4,
            2023 => 6,
            2022 => 8,
            2021 => 8,
            2020 => 8,
            2019 => 8,
            2018 => 8,
        ];
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $courses = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah',
            'enrollmentMataKuliah.tahunAkademik',
            'angkatanKelas.angkatan',
        ])->get();

        $enrollmentsByAk = EnrollmentKelas::all()->groupBy('angkatan_kelas_id');

        if ($courses->isEmpty() || $enrollmentsByAk->isEmpty()) {
            return;
        }

        $maxGradedSemByAngkatan = self::getMaxGradedSemesterByAngkatan();
        NilaiMahasiswa::query()->delete();

        $now = now();
        $records = [];

        foreach ($courses as $course) {
            $mk = $course->enrollmentMataKuliah?->mataKuliah;
            $ta = $course->enrollmentMataKuliah?->tahunAkademik;
            $angkatan = (int) ($course->angkatanKelas?->angkatan?->angkatan ?? 0);

            if (! $mk || ! $ta || ! isset($maxGradedSemByAngkatan[$angkatan])) {
                continue;
            }

            $sem = EnrollmentMataKuliahSeeder::extractSemesterFromKode($mk->kode_mata_kuliah);
            $maxGradedSem = $maxGradedSemByAngkatan[$angkatan];

            // Hanya buat nilai untuk semester yang sudah selesai ditempuh
            if ($sem > $maxGradedSem) {
                continue;
            }

            $studentEnrollments = $enrollmentsByAk->get($course->angkatan_kelas_id, collect());
            foreach ($studentEnrollments as $enrollment) {
                $studentId = $enrollment->id_mahasiswa;

                // Menghasilkan nilai angka realistis dengan distribusi performa mahasiswa
                $biasSeed = crc32("student_bias_{$studentId}") % 100;
                if ($biasSeed < 25) {
                    $base = 82.0; // Cum laude (~25%)
                } elseif ($biasSeed < 80) {
                    $base = 74.5; // Sangat Memuaskan (~55%)
                } elseif ($biasSeed < 95) {
                    $base = 67.0; // Memuaskan (~15%)
                } else {
                    $base = 58.0; // Cukup (~5%)
                }

                $courseVarSeed = ((crc32("{$studentId}_{$course->id}_{$mk->kode_mata_kuliah}") % 1500) / 100) - 7.5;
                $nilaiAngka = round(max(45, min(97, $base + $courseVarSeed)), 2);
                $calc = NilaiMahasiswa::hitungNilaiHurufDanBobot($nilaiAngka);
                $taSlug = Str::slug("{$ta->tahun}-{$ta->semester}", '-');
                $mkSlug = Str::slug($mk->kode_mata_kuliah, '-');

                $records[] = [
                    'mata_kuliah_angkatan_kelas_id' => $course->id,
                    'mahasiswa_id' => $studentId,
                    'tahun_akademik_id' => $ta->id,
                    'nilai_angka' => $nilaiAngka,
                    'nilai_huruf' => $calc['nilai_huruf'],
                    'bobot' => $calc['bobot'],
                    'link_nilai' => "https://siakre.polines.ac.id/nilai/{$taSlug}/{$mkSlug}/kelas-{$course->angkatan_kelas_id}.xlsx",
                    'link_evidence' => "https://siakre.polines.ac.id/evidence-nilai/{$taSlug}/{$mkSlug}/mhs-{$studentId}.pdf",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($records, 1000) as $chunk) {
            NilaiMahasiswa::insert($chunk);
        }
    }
}
