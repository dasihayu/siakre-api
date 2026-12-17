<?php

use App\Models\AnggotaUpps;
use App\Models\Angkatan;
use App\Models\CplIndikator;
use App\Models\EvidenceIndikator;
use App\Models\EvidenceKegiatanMahasiswa;
use App\Models\IndikatorLam;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use App\Models\PerguruanTinggi;
use App\Models\PrestasiMahasiswa;
use App\Models\Rps;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('database seeder populates all previously missing tables and columns idempotently', function () {
    $this->seed(DatabaseSeeder::class);

    // Pastikan semua tabel yang sebelumnya kosong kini terisi
    expect(Rps::count())->toBeGreaterThan(0);
    expect(Rps::where('status', 'Aktif')->count())->toBeGreaterThan(0);
    expect(Rps::where('status', 'Arsip')->count())->toBeGreaterThan(0);
    expect(Rps::where('status', 'Draft')->count())->toBeGreaterThan(0);

    expect(IndikatorLam::count())->toBeGreaterThan(0);
    expect(CplIndikator::count())->toBeGreaterThan(0);
    expect(EvidenceIndikator::where('tipe_sumber', 'nilai_mahasiswa')->count())->toBeGreaterThan(0);
    expect(EvidenceIndikator::where('tipe_sumber', 'prestasi_mahasiswa')->count())->toBeGreaterThan(0);
    expect(EvidenceIndikator::where('tipe_sumber', 'kegiatan_mahasiswa')->count())->toBeGreaterThan(0);
    expect(EvidenceKegiatanMahasiswa::count())->toBeGreaterThan(0);
    expect(DB::table('riwayat_status_mahasiswa')->count())->toBeGreaterThan(0);

    // Pastikan kolom-kolom baru pada tabel eksisting terisi
    $pt = PerguruanTinggi::where('kode_pt', 'PT001')->first();
    expect($pt?->sk_pendirian)->not->toBeNull();
    expect($pt?->tanggal_sk_pendirian)->not->toBeNull();

    expect(AnggotaUpps::whereNotNull('parent_id')->count())->toBeGreaterThan(0);
    expect(AnggotaUpps::where('urutan_tampil', '>', 0)->count())->toBe(AnggotaUpps::count());
    expect(AnggotaUpps::whereNotNull('periode_mulai')->count())->toBe(AnggotaUpps::count());

    expect(MataKuliah::whereNull('semester')->count())->toBe(0);
    expect(MataKuliah::whereNull('jenis')->count())->toBe(0);
    expect(MataKuliah::whereNull('sks_teori')->count())->toBe(0);
    expect(MataKuliah::whereNull('sks_praktik')->count())->toBe(0);
    expect(DB::table('mata_kuliah_cpl')->where('bobot', '<', 100)->count())->toBeGreaterThan(0);

    expect(Angkatan::whereNull('jumlah_pendaftar')->count())->toBe(0);

    expect(Mahasiswa::whereNull('id_prodi')->count())->toBe(0);
    expect(Mahasiswa::whereNull('kewarganegaraan')->count())->toBe(0);
    expect(Mahasiswa::whereNull('asal_sekolah_pt')->count())->toBe(0);
    expect(Mahasiswa::whereNull('id_status_terkini')->count())->toBe(0);
    expect(Mahasiswa::where('kewarganegaraan', 'WNA')->count())->toBeGreaterThan(0);

    expect(PrestasiMahasiswa::whereNull('id_jenis_prestasi')->count())->toBe(0);
    expect(MataKuliahAngkatanKelas::whereNull('dosen_id')->count())->toBe(0);
    expect(NilaiMahasiswa::whereNull('link_nilai')->count())->toBe(0);
    expect(NilaiMahasiswa::whereNull('link_evidence')->count())->toBe(0);

    // Pastikan seeder idempoten saat dijalankan kedua kali tanpa error FK/duplikasi
    $rpsCountBefore = Rps::count();
    $indikatorCountBefore = IndikatorLam::count();
    $evidenceKegiatanBefore = EvidenceKegiatanMahasiswa::count();

    $this->seed(DatabaseSeeder::class);

    expect(Rps::count())->toBe($rpsCountBefore);
    expect(IndikatorLam::count())->toBe($indikatorCountBefore);
    expect(EvidenceKegiatanMahasiswa::count())->toBe($evidenceKegiatanBefore);
});

test('seeded dummy data powers assessment gap, prestasi summary, rps, and evidence indikator endpoints', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', 'administrator@polines.ac.id')->firstOrFail();
    $token = auth('api')->login($admin);

    // 1. Assessment gap: rasio_mahasiswa_baru_pendaftar kini memiliki skor aktual
    $gapResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/assessment/pendidikan/gap?angkatan=2022')
        ->assertOk();

    $criteria = collect($gapResponse->json('data.criteria'))->keyBy('kode');
    expect($criteria->get('rasio_mahasiswa_baru_pendaftar')['skor_aktual'])->not->toBeNull();
    expect($criteria->get('ketercapaian_cpl')['skor_aktual'])->not->toBeNull();
    expect($criteria->get('kelulusan_tepat_waktu')['skor_aktual'])->not->toBeNull();
    expect($criteria->get('rata_rata_ipk')['skor_aktual'])->not->toBeNull();

    // 2. Prestasi summary: rincian tingkat terisi (tidak nol semua)
    $summaryResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/prestasi-mahasiswa/summary')
        ->assertOk();

    $tingkat = $summaryResponse->json('data.rincian_tingkat');
    expect($tingkat['nasional'])->toBeGreaterThan(0);
    expect($tingkat['internasional'])->toBeGreaterThan(0);
    expect($tingkat['regional'])->toBeGreaterThan(0);
    expect($tingkat['lokal'])->toBeGreaterThan(0);

    // 3. RPS endpoint mengembalikan data
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/rps')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'Aktif');

    // 4. Evidence indikator endpoint mengembalikan bukti terpetakan
    $indikatorPrestasi = IndikatorLam::where('kode_indikator', 'LAM-C3.2')->firstOrFail();
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/evidence-indikator/{$indikatorPrestasi->id}")
        ->assertOk()
        ->assertJsonPath('data.indikator.kode_indikator', 'LAM-C3.2');
});
