<?php

use App\Enums\JenisEvidencePrestasi;
use App\Models\Angkatan;
use App\Models\AngkatanKelas;
use App\Models\EnrollmentKelas;
use App\Models\EvidencePrestasiMahasiswa;
use App\Models\JenisPrestasi;
use App\Models\Kelas;
use App\Models\Mahasiswa;
use App\Models\PrestasiMahasiswa;
use App\Models\Prodi;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('unauthenticated user cannot access prestasi mahasiswa endpoints', function () {
    $this->getJson('/api/prestasi-mahasiswa')->assertStatus(401);
});

test('authenticated user can list prestasi mahasiswa with evidence relations', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $prestasi = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara 1 OSN',
        'tahun' => 2024,
    ]);

    EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/sertifikat-osn.pdf',
        'jenis_evidence' => JenisEvidencePrestasi::SERTIFIKAT->value,
        'judul' => 'Sertifikat Juara 1 OSN',
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/prestasi-mahasiswa');

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Berhasil mengambil data Prestasi Mahasiswa',
        ]);

    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.evidence'))->toHaveCount(1);
    expect($response->json('data.0.evidence.0.url'))->toBe('https://storage.polines.ac.id/sertifikat-osn.pdf');

    // Filter by id_mahasiswa
    $otherMhs = Mahasiswa::create([
        'nim' => 33424102,
        'nama_mahasiswa' => 'Mahasiswa Lain',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
    ]);
    PrestasiMahasiswa::create([
        'id_mahasiswa' => $otherMhs->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara Lain',
        'tahun' => 2024,
    ]);

    $filtered = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/prestasi-mahasiswa?id_mahasiswa={$mahasiswa->id}")
        ->assertOk();

    expect($filtered->json('data'))->toHaveCount(1);
    expect($filtered->json('data.0.nama_aktivitas'))->toBe('Juara 1 OSN');
});

test('authenticated user can create prestasi mahasiswa with batch evidence', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $payload = [
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara 1 OSN',
        'tahun' => 2024,
        'evidence' => [
            [
                'url' => 'https://storage.polines.ac.id/sertifikat-osn.pdf',
                'jenis_evidence' => 'Sertifikat',
                'judul' => 'Sertifikat Juara 1 OSN',
            ],
            [
                'url' => 'https://kemahasiswaan.polines.ac.id/foto-osn.jpg',
                'jenis_evidence' => 'Foto Kegiatan',
                'judul' => 'Dokumentasi Penyerahan Medali',
            ],
        ],
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/prestasi-mahasiswa', $payload);

    $response->assertStatus(201)
        ->assertJson([
            'success' => true,
            'message' => 'Data Prestasi Mahasiswa berhasil ditambahkan',
            'data' => [
                'nama_aktivitas' => 'Juara 1 OSN',
                'tahun' => 2024,
            ],
        ]);

    $this->assertDatabaseHas('prestasi_mahasiswa', [
        'nama_aktivitas' => 'Juara 1 OSN',
    ]);

    $this->assertDatabaseHas('evidence_prestasi_mahasiswa', [
        'url' => 'https://storage.polines.ac.id/sertifikat-osn.pdf',
        'jenis_evidence' => 'Sertifikat',
        'judul' => 'Sertifikat Juara 1 OSN',
    ]);

    $this->assertDatabaseHas('evidence_prestasi_mahasiswa', [
        'url' => 'https://kemahasiswaan.polines.ac.id/foto-osn.jpg',
        'jenis_evidence' => 'Foto Kegiatan',
        'judul' => 'Dokumentasi Penyerahan Medali',
    ]);

    expect($response->json('data.evidence'))->toHaveCount(2);
});

test('authenticated user can create prestasi mahasiswa with simple string urls in evidence', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $payload = [
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Finalis Lomba Coding',
        'tahun' => 2025,
        'evidence' => [
            'https://storage.polines.ac.id/bukti-coding.pdf',
        ],
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/prestasi-mahasiswa', $payload);

    $response->assertStatus(201);

    $this->assertDatabaseHas('evidence_prestasi_mahasiswa', [
        'url' => 'https://storage.polines.ac.id/bukti-coding.pdf',
        'jenis_evidence' => 'Sertifikat',
    ]);
});

test('fails to create prestasi mahasiswa with invalid url in evidence', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $payload = [
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara 1 OSN',
        'tahun' => 2024,
        'evidence' => [
            'bukan-tautan-valid',
        ],
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/prestasi-mahasiswa', $payload);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['evidence.0.url']);
});

test('fails to create prestasi mahasiswa with invalid jenis_evidence in evidence', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $payload = [
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara 1 OSN',
        'tahun' => 2024,
        'evidence' => [
            [
                'url' => 'https://example.com/sertifikat.pdf',
                'jenis_evidence' => 'TipeNgawur',
            ],
        ],
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/prestasi-mahasiswa', $payload);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['evidence.0.jenis_evidence']);
});

test('authenticated user can view detail of prestasi mahasiswa', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $prestasi = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara 1 OSN',
        'tahun' => 2024,
    ]);

    EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/detail.pdf',
        'jenis_evidence' => 'Piagam',
        'judul' => 'Piagam Penghargaan',
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/prestasi-mahasiswa/{$prestasi->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'data' => [
                'id' => $prestasi->id,
                'nama_aktivitas' => 'Juara 1 OSN',
            ],
        ]);

    expect($response->json('data.evidence'))->toHaveCount(1);
    expect($response->json('data.evidence.0.jenis_evidence'))->toBe('Piagam');
});

test('authenticated user can update prestasi mahasiswa and sync batch evidence', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $prestasi = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara Lama',
        'tahun' => 2023,
    ]);

    $existingEvidence1 = EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/old-1.pdf',
        'jenis_evidence' => 'Sertifikat',
        'judul' => 'Old 1',
    ]);

    $existingEvidence2 = EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/old-2.pdf',
        'jenis_evidence' => 'Sertifikat',
        'judul' => 'Old 2',
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/prestasi-mahasiswa/{$prestasi->id}", [
            'id_mahasiswa' => $mahasiswa->id,
            'id_jenis_prestasi' => $jenisPrestasi->id,
            'nama_aktivitas' => 'Juara Baru',
            'tahun' => 2024,
            'evidence' => [
                [
                    'id' => $existingEvidence1->id,
                    'url' => 'https://storage.polines.ac.id/updated-1.pdf',
                    'jenis_evidence' => 'Piagam',
                    'judul' => 'Updated 1',
                ],
                [
                    'url' => 'https://storage.polines.ac.id/new-3.pdf',
                    'jenis_evidence' => 'Publikasi',
                    'judul' => 'New 3',
                ],
            ],
        ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Data Prestasi Mahasiswa berhasil diupdate',
        ]);

    $this->assertDatabaseHas('prestasi_mahasiswa', [
        'id' => $prestasi->id,
        'nama_aktivitas' => 'Juara Baru',
    ]);

    // Evidence 1 diupdate
    $this->assertDatabaseHas('evidence_prestasi_mahasiswa', [
        'id' => $existingEvidence1->id,
        'url' => 'https://storage.polines.ac.id/updated-1.pdf',
        'jenis_evidence' => 'Piagam',
    ]);

    // Evidence 2 di-remove karena tidak disertakan dalam array
    $this->assertDatabaseMissing('evidence_prestasi_mahasiswa', [
        'id' => $existingEvidence2->id,
    ]);

    // Evidence 3 baru ditambahkan
    $this->assertDatabaseHas('evidence_prestasi_mahasiswa', [
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/new-3.pdf',
        'jenis_evidence' => 'Publikasi',
    ]);
});

test('updating prestasi mahasiswa without evidence key leaves existing evidence intact', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $prestasi = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Juara Lama',
        'tahun' => 2023,
    ]);

    $evidence = EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/keep-me.pdf',
        'jenis_evidence' => 'Sertifikat',
        'judul' => 'Tetap Ada',
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/prestasi-mahasiswa/{$prestasi->id}", [
            'id_mahasiswa' => $mahasiswa->id,
            'id_jenis_prestasi' => $jenisPrestasi->id,
            'nama_aktivitas' => 'Juara Terupdate',
            'tahun' => 2024,
        ]);

    $response->assertStatus(200);

    $this->assertDatabaseHas('evidence_prestasi_mahasiswa', [
        'id' => $evidence->id,
        'url' => 'https://storage.polines.ac.id/keep-me.pdf',
    ]);
});

test('authenticated user can delete prestasi mahasiswa and its child evidence', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $jenisPrestasi = JenisPrestasi::create([
        'kode' => 'JP01',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);

    $prestasi = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $jenisPrestasi->id,
        'nama_aktivitas' => 'Prestasi Hapus',
        'tahun' => 2024,
    ]);

    $evidence = EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasi->id,
        'url' => 'https://storage.polines.ac.id/delete-me.pdf',
        'jenis_evidence' => 'Sertifikat',
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/prestasi-mahasiswa/{$prestasi->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Data berhasil dihapus',
        ]);

    $this->assertDatabaseMissing('prestasi_mahasiswa', [
        'id' => $prestasi->id,
    ]);

    $this->assertDatabaseMissing('evidence_prestasi_mahasiswa', [
        'id' => $evidence->id,
    ]);
});

test('unauthenticated user cannot access prestasi mahasiswa summary endpoint', function () {
    $response = $this->getJson('/api/prestasi-mahasiswa/summary');

    $response->assertUnauthorized();
});

test('authenticated user can retrieve prestasi summary grouped by tingkat and tahun with evidence and meta', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $mahasiswa = Mahasiswa::create([
        'nim' => 33424101,
        'nama_mahasiswa' => 'Andrian Amirudin',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'baru',
        'masa_studi_bulan' => 48,
    ]);

    $lokal = JenisPrestasi::create([
        'kode' => 'JP-LOK',
        'nama' => 'Juara Lokal',
        'kategori' => 'Akademik',
        'tingkat' => 'Lokal',
        'is_active' => true,
    ]);
    $nasional = JenisPrestasi::create([
        'kode' => 'JP-NAS',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);
    $internasional = JenisPrestasi::create([
        'kode' => 'JP-INT',
        'nama' => 'Juara Internasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Internasional',
        'is_active' => true,
    ]);

    $prestasiLokal = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $lokal->id,
        'nama_aktivitas' => 'Lomba Kampus 2024',
        'tahun' => 2024,
    ]);
    $prestasiNasional = PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $nasional->id,
        'nama_aktivitas' => 'GEMASTIK 2025',
        'tahun' => 2025,
    ]);
    PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => $internasional->id,
        'nama_aktivitas' => 'Huawei ICT 2025',
        'tahun' => 2025,
    ]);
    PrestasiMahasiswa::create([
        'id_mahasiswa' => $mahasiswa->id,
        'id_jenis_prestasi' => null,
        'nama_aktivitas' => 'Prestasi Tanpa Kategori 2025',
        'tahun' => 2025,
    ]);

    EvidencePrestasiMahasiswa::create([
        'id_prestasi_mahasiswa' => $prestasiNasional->id,
        'url' => 'https://storage.polines.ac.id/gemastik-2025.pdf',
        'jenis_evidence' => JenisEvidencePrestasi::SERTIFIKAT->value,
        'judul' => 'Sertifikat GEMASTIK',
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/prestasi-mahasiswa/summary');

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'code' => 200,
            'message' => 'Berhasil mengambil ringkasan prestasi mahasiswa',
            'data' => [
                'filter' => [
                    'id_prodi' => null,
                    'tahun' => null,
                ],
                'total_prestasi' => 4,
                'rincian_tingkat' => [
                    'lokal' => 1,
                    'regional' => 0,
                    'nasional' => 1,
                    'internasional' => 1,
                ],
                'rekap_per_tahun' => [
                    [
                        'tahun' => 2025,
                        'total' => 3,
                        'lokal' => 0,
                        'regional' => 0,
                        'nasional' => 1,
                        'internasional' => 1,
                    ],
                    [
                        'tahun' => 2024,
                        'total' => 1,
                        'lokal' => 1,
                        'regional' => 0,
                        'nasional' => 0,
                        'internasional' => 0,
                    ],
                ],
            ],
            'meta' => [
                'total' => 4,
                'current_page' => 1,
                'last_page' => 1,
                'source' => 'siakre-api-akademik',
            ],
        ]);

    $daftar = collect($response->json('data.daftar_prestasi'));
    expect($daftar)->toHaveCount(4);

    $itemTanpaJenis = $daftar->firstWhere('nama_aktivitas', 'Prestasi Tanpa Kategori 2025');
    expect($itemTanpaJenis['id_jenis_prestasi'])->toBeNull()
        ->and($itemTanpaJenis['kategori'])->toBeNull()
        ->and($itemTanpaJenis['tingkat'])->toBeNull()
        ->and($itemTanpaJenis['evidence'])->toBe([]);

    $itemGemastik = $daftar->firstWhere('id', $prestasiNasional->id);
    expect($itemGemastik['evidence'])->toHaveCount(1)
        ->and($itemGemastik['evidence'][0]['url'])->toBe('https://storage.polines.ac.id/gemastik-2025.pdf')
        ->and($itemGemastik['evidence'][0]['jenis_evidence'])->toBe('Sertifikat');

    $itemLokal = $daftar->firstWhere('id', $prestasiLokal->id);
    expect($itemLokal['tingkat'])->toBe('Lokal');
});

test('prestasi summary filters by id_prodi, tahun, page, and per_page', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodiA = Prodi::create(['kode_prodi' => 'PR01', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $prodiB = Prodi::create(['kode_prodi' => 'PR02', 'nama_prodi' => 'IK', 'akreditasi' => 'Baik']);
    $ta = TahunAkademik::create(['tahun' => '2025']);
    $kelasA = Kelas::create(['kelas' => 'TRK-1A']);
    $kelasB = Kelas::create(['kelas' => 'IK-1A']);
    $angkatan = Angkatan::create(['angkatan' => 2024]);

    $akA = AngkatanKelas::create([
        'kelas_id' => $kelasA->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodiA->id,
        'tahun_akademik_id' => $ta->id,
    ]);
    $akB = AngkatanKelas::create([
        'kelas_id' => $kelasB->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodiB->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    $mhsA = Mahasiswa::create([
        'nim' => 43324001,
        'nama_mahasiswa' => 'Mahasiswa Prodi A',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'baru',
        'masa_studi_bulan' => 48,
    ]);
    $mhsB = Mahasiswa::create([
        'nim' => 43324002,
        'nama_mahasiswa' => 'Mahasiswa Prodi B',
        'tahun_masuk' => 2024,
        'jenis_pendaftaran' => 'baru',
        'masa_studi_bulan' => 48,
    ]);

    EnrollmentKelas::create([
        'id_mahasiswa' => $mhsA->id,
        'angkatan_kelas_id' => $akA->id,
        'prodi_id' => $prodiA->id,
    ]);
    EnrollmentKelas::create([
        'id_mahasiswa' => $mhsB->id,
        'angkatan_kelas_id' => $akB->id,
        'prodi_id' => $prodiB->id,
    ]);

    $nasional = JenisPrestasi::create([
        'kode' => 'JP-NAS',
        'nama' => 'Juara Nasional',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
    ]);
    $lokal = JenisPrestasi::create([
        'kode' => 'JP-LOK',
        'nama' => 'Juara Lokal',
        'kategori' => 'Non-Akademik',
        'tingkat' => 'Lokal',
        'is_active' => true,
    ]);

    PrestasiMahasiswa::create([
        'id_mahasiswa' => $mhsA->id,
        'id_jenis_prestasi' => $nasional->id,
        'nama_aktivitas' => 'Prodi A 2025 #1',
        'tahun' => 2025,
    ]);
    PrestasiMahasiswa::create([
        'id_mahasiswa' => $mhsA->id,
        'id_jenis_prestasi' => $lokal->id,
        'nama_aktivitas' => 'Prodi A 2025 #2',
        'tahun' => 2025,
    ]);
    PrestasiMahasiswa::create([
        'id_mahasiswa' => $mhsA->id,
        'id_jenis_prestasi' => $nasional->id,
        'nama_aktivitas' => 'Prodi A 2024',
        'tahun' => 2024,
    ]);
    PrestasiMahasiswa::create([
        'id_mahasiswa' => $mhsB->id,
        'id_jenis_prestasi' => $nasional->id,
        'nama_aktivitas' => 'Prodi B 2025',
        'tahun' => 2025,
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/prestasi-mahasiswa/summary?id_prodi={$prodiA->id}&tahun=2025&page=2&per_page=1");

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'data' => [
                'filter' => [
                    'id_prodi' => $prodiA->id,
                    'tahun' => 2025,
                ],
                'total_prestasi' => 2,
                'rincian_tingkat' => [
                    'lokal' => 1,
                    'regional' => 0,
                    'nasional' => 1,
                    'internasional' => 0,
                ],
            ],
            'meta' => [
                'total' => 2,
                'current_page' => 2,
                'last_page' => 2,
                'source' => 'siakre-api-akademik',
            ],
        ]);

    expect($response->json('data.daftar_prestasi'))->toHaveCount(1)
        ->and($response->json('data.daftar_prestasi.0.nama_aktivitas'))->toBe('Prodi A 2025 #1');
});

test('prestasi summary returns empty lists when no records match', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/prestasi-mahasiswa/summary?tahun=2099');

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'data' => [
                'total_prestasi' => 0,
                'rincian_tingkat' => [
                    'lokal' => 0,
                    'regional' => 0,
                    'nasional' => 0,
                    'internasional' => 0,
                ],
                'rekap_per_tahun' => [],
                'daftar_prestasi' => [],
            ],
            'meta' => [
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
                'source' => 'siakre-api-akademik',
            ],
        ]);
});

test('prestasi summary validates query parameters', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/prestasi-mahasiswa/summary?id_prodi=999999&tahun=1800&per_page=500');

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['id_prodi', 'tahun', 'per_page']);
});
