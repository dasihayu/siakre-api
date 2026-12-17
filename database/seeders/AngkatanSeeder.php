<?php

namespace Database\Seeders;

use App\Models\Angkatan;
use Illuminate\Database\Seeder;

class AngkatanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $cohorts = [
            2018 => 245,
            2019 => 260,
            2020 => 278,
            2021 => 295,
            2022 => 310,
            2023 => 328,
            2024 => 342,
            2025 => 355,
            2026 => 370,
        ];

        foreach ($cohorts as $year => $jumlahPendaftar) {
            Angkatan::updateOrCreate(
                ['angkatan' => $year],
                [
                    'angkatan' => $year,
                    'jumlah_pendaftar' => $jumlahPendaftar,
                ]
            );
        }
    }
}
