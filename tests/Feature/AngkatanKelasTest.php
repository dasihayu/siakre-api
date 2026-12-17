<?php

use App\Models\Angkatan;
use App\Models\AngkatanKelas;
use App\Models\EnrollmentKelas;
use App\Models\EnrollmentMataKuliah;
use App\Models\Kelas;
use App\Models\Kurikulum;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\Prodi;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

test('unauthenticated user cannot access angkatan kelas endpoints', function () {
    $this->getJson('/api/angkatan-kelas')->assertStatus(401);
});

test('authenticated user can list angkatan kelas', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR01', 'nama_prodi' => 'Informatika', 'akreditasi' => 'Unggul']);
    $ta = TahunAkademik::create(['tahun' => '2026']);
    $kelas = Kelas::create(['kelas' => 'TI-2A']); // Sesuaikan kolom tabel kelas
    $angkatan = Angkatan::create(['angkatan' => 2024]);

    AngkatanKelas::create([
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/angkatan-kelas');

    $response->assertStatus(200)->assertJson(['success' => true]);
    expect($response->json('data'))->toHaveCount(1);
});

test('authenticated user can create angkatan kelas', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR02', 'nama_prodi' => 'Sistem Informasi', 'akreditasi' => 'Baik']);
    $ta = TahunAkademik::create(['tahun' => '2026']);
    $kelas = Kelas::create(['kelas' => 'SI-1B']);
    $angkatan = Angkatan::create(['angkatan' => 2026]);

    $payload = [
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/angkatan-kelas', $payload);

    $response->assertStatus(201)
        ->assertJson([
            'success' => true,
            'message' => 'Data Angkatan Kelas berhasil ditambahkan',
        ]);

    $this->assertDatabaseHas('angkatan_kelas', [
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
    ]);
});

test('authenticated user can view detail, update, and delete angkatan kelas', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR03', 'nama_prodi' => 'Teknik Komputer', 'akreditasi' => 'Unggul']);
    $ta = TahunAkademik::create(['tahun' => '2027']);
    $kelas = Kelas::create(['kelas' => 'TK-3C']);
    $kelasBaru = Kelas::create(['kelas' => 'TK-3D']); // Untuk tes update
    $angkatan = Angkatan::create(['angkatan' => 2025]);

    $angkatanKelas = AngkatanKelas::create([
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    // View
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan-kelas/{$angkatanKelas->id}")
        ->assertStatus(200)
        ->assertJsonPath('data.kelas_id', $kelas->id);

    // Update
    $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/angkatan-kelas/{$angkatanKelas->id}", [
            'kelas_id' => $kelasBaru->id,
            'angkatan_id' => $angkatan->id,
            'prodi_id' => $prodi->id,
            'tahun_akademik_id' => $ta->id,
        ])
        ->assertStatus(200);

    $this->assertDatabaseHas('angkatan_kelas', [
        'id' => $angkatanKelas->id,
        'kelas_id' => $kelasBaru->id,
    ]);

    // Delete
    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/angkatan-kelas/{$angkatanKelas->id}")
        ->assertStatus(200);

    $this->assertDatabaseMissing('angkatan_kelas', [
        'id' => $angkatanKelas->id,
    ]);
});

test('authenticated user can get mahasiswa per angkatan kelas', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR-AKMHS', 'nama_prodi' => 'Teknik Elektro', 'akreditasi' => 'A']);
    $ta = TahunAkademik::create(['tahun' => 2026]);
    $kelas = Kelas::create(['kelas' => 'TE-1A']);
    $angkatan = Angkatan::create(['angkatan' => 2026]);

    $ak1 = AngkatanKelas::create([
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    $ak2 = AngkatanKelas::create([
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    $mhs1 = Mahasiswa::create([
        'nim' => 11112222,
        'nama_mahasiswa' => 'Mahasiswa Satu',
        'tahun_masuk' => 2026,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    $mhs2 = Mahasiswa::create([
        'nim' => 33334444,
        'nama_mahasiswa' => 'Mahasiswa Dua',
        'tahun_masuk' => 2026,
        'jenis_pendaftaran' => 'Reguler',
        'masa_studi_bulan' => 48,
    ]);

    EnrollmentKelas::create([
        'id_mahasiswa' => $mhs1->id,
        'angkatan_kelas_id' => $ak1->id,
        'prodi_id' => $prodi->id,
    ]);

    EnrollmentKelas::create([
        'id_mahasiswa' => $mhs2->id,
        'angkatan_kelas_id' => $ak2->id,
        'prodi_id' => $prodi->id,
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan-kelas/{$ak1->id}/mahasiswa");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Berhasil mengambil data Mahasiswa per Angkatan Kelas',
        ]);

    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.nama_mahasiswa'))->toBe('Mahasiswa Satu');
    expect($response->json('data.0.enrollment_id'))->not->toBeNull();

    // 404 test
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/angkatan-kelas/99999/mahasiswa')
        ->assertStatus(404);
});

test('authenticated user can get mata kuliah per angkatan kelas', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR-AKMK', 'nama_prodi' => 'Teknik Elektro', 'akreditasi' => 'A']);
    $kurikulum = Kurikulum::create([
        'id_prodi' => $prodi->id,
        'nama_kurikulum' => 'K24',
        'berlaku_sampai' => 2028,
        'sk_kurikulum' => 'SK01',
    ]);
    $mk = MataKuliah::create([
        'id_kurikulum' => $kurikulum->id,
        'kode_mata_kuliah' => 'MK-AK1',
        'nama_mata_kuliah' => 'Elektronika Analog',
        'sks' => 3,
    ]);
    $ta = TahunAkademik::create(['tahun' => 2026]);
    $kelas = Kelas::create(['kelas' => 'TE-2A']);
    $angkatan = Angkatan::create(['angkatan' => 2026]);

    $ak = AngkatanKelas::create([
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    $emk = EnrollmentMataKuliah::create([
        'tahun_akademik_id' => $ta->id,
        'mata_kuliah_id' => $mk->id,
    ]);

    MataKuliahAngkatanKelas::create([
        'enrollment_mata_kuliah_id' => $emk->id,
        'angkatan_kelas_id' => $ak->id,
    ]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan-kelas/{$ak->id}/mata-kuliah");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Berhasil mengambil data Mata Kuliah per Angkatan Kelas',
        ]);

    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.nama_mata_kuliah'))->toBe('Elektronika Analog');
    expect($response->json('data.0.mata_kuliah_angkatan_kelas_id'))->not->toBeNull();

    // 404 test
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/angkatan-kelas/99999/mata-kuliah')
        ->assertStatus(404);
});

test('assigning class to angkatan automatically enrolls curriculum courses for current semester and sync endpoint adds newly created courses', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR-AUTO', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $kurikulum = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'Kurikulum Auto 2026', 'berlaku_sampai' => 2030]);

    $mkSem1A = MataKuliah::create(['id_kurikulum' => $kurikulum->id, 'kode_mata_kuliah' => 'AU-101', 'nama_mata_kuliah' => 'Algo 1', 'sks' => 3, 'semester' => 1]);
    $mkSem1B = MataKuliah::create(['id_kurikulum' => $kurikulum->id, 'kode_mata_kuliah' => 'AU-102', 'nama_mata_kuliah' => 'Basis Data 1', 'sks' => 3, 'semester' => 1]);
    $mkSem2 = MataKuliah::create(['id_kurikulum' => $kurikulum->id, 'kode_mata_kuliah' => 'AU-201', 'nama_mata_kuliah' => 'Struktur Data 2', 'sks' => 3, 'semester' => 2]);

    $ta = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $kelas = Kelas::create(['kelas' => 'TI-1A']);
    $angkatan = Angkatan::create(['angkatan' => 2026, 'id_kurikulum' => $kurikulum->id]);

    $createRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/angkatan-kelas', [
            'kelas_id' => $kelas->id,
            'angkatan_id' => $angkatan->id,
            'prodi_id' => $prodi->id,
            'tahun_akademik_id' => $ta->id,
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.mata_kuliah_ditambahkan', 2)
        ->assertJsonPath('data.jumlah_mata_kuliah', 2);

    $akId = $createRes->json('data.id');

    $enrolledMkIds = MataKuliahAngkatanKelas::with('enrollmentMataKuliah')
        ->where('angkatan_kelas_id', $akId)
        ->get()
        ->pluck('enrollmentMataKuliah.mata_kuliah_id')
        ->all();

    expect($enrolledMkIds)->toContain($mkSem1A->id, $mkSem1B->id);
    expect($enrolledMkIds)->not->toContain($mkSem2->id);

    // Tambah MK baru di Semester 1, lalu panggil sync-mata-kuliah
    $mkSem1C = MataKuliah::create(['id_kurikulum' => $kurikulum->id, 'kode_mata_kuliah' => 'AU-103', 'nama_mata_kuliah' => 'Matematika Diskrit', 'sks' => 2, 'semester' => 1]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/angkatan-kelas/{$akId}/sync-mata-kuliah")
        ->assertOk()
        ->assertJsonPath('data.mata_kuliah_ditambahkan', 1)
        ->assertJsonPath('data.total_mata_kuliah', 3);

    expect(
        MataKuliahAngkatanKelas::where('angkatan_kelas_id', $akId)
            ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mkSem1C->id))
            ->exists()
    )->toBeTrue();
});

test('can enroll students into angkatan kelas via single, existing, bulk array, CSV import, and remove enrollment', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR-MHS', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $ta = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $kelas = Kelas::create(['kelas' => 'TI-1A']);
    $angkatan = Angkatan::create(['angkatan' => 2026]);

    $ak = AngkatanKelas::create([
        'kelas_id' => $kelas->id,
        'angkatan_id' => $angkatan->id,
        'prodi_id' => $prodi->id,
        'tahun_akademik_id' => $ta->id,
    ]);

    // 1. Satuan mahasiswa baru (NIM format titik otomatis dinormalisasi)
    $singleRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/angkatan-kelas/{$ak->id}/mahasiswa", [
            'nim' => '4.33.26.0.01',
            'nama_mahasiswa' => 'Budi Satuan',
            'jenis_pendaftaran' => 'baru',
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.added_count', 1)
        ->assertJsonPath('data.created_mahasiswa_count', 1);

    $this->assertDatabaseHas('data_mahasiswa', ['nim' => 43326001, 'nama_mahasiswa' => 'Budi Satuan', 'tahun_masuk' => 2026, 'id_prodi' => $prodi->id]);
    $firstEnrollmentId = $singleRes->json('data.enrollment_ids.0');

    // 2. Enroll mahasiswa yang sudah ada di master data_mahasiswa
    $existingMhs = Mahasiswa::create([
        'nim' => 43326002,
        'id_prodi' => $prodi->id,
        'nama_mahasiswa' => 'Siti Existing',
        'tahun_masuk' => 2026,
        'jenis_pendaftaran' => 'baru',
    ]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/angkatan-kelas/{$ak->id}/mahasiswa", [
            'mahasiswa_ids' => [$existingMhs->id],
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.added_count', 1)
        ->assertJsonPath('data.created_mahasiswa_count', 0);

    // 3. Bulk array (1 duplikat sudah terdaftar + 2 baru)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/angkatan-kelas/{$ak->id}/mahasiswa", [
            'mahasiswa' => [
                ['nim' => '43326001', 'nama_mahasiswa' => 'Budi Satuan'],
                ['nim' => '43326003', 'nama_mahasiswa' => 'Andi Bulk'],
                ['nim' => '43326004', 'nama_mahasiswa' => 'Dewi Bulk'],
            ],
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.added_count', 2)
        ->assertJsonPath('data.skipped_count', 1);

    // 4. Bulk import CSV
    $csvContent = "nim,nama_mahasiswa,jenis_pendaftaran,asal_sekolah_pt\n43326005,Rina CSV,baru,SMAN 1 Semarang\n43326006,Dodi CSV,transfer,Politeknik Lain\n";
    $file = UploadedFile::fake()->createWithContent('mahasiswa.csv', $csvContent);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->post("/api/angkatan-kelas/{$ak->id}/mahasiswa/import", ['file' => $file])
        ->assertStatus(201)
        ->assertJsonPath('data.added_count', 2)
        ->assertJsonPath('data.created_mahasiswa_count', 2);

    expect(EnrollmentKelas::where('angkatan_kelas_id', $ak->id)->count())->toBe(6);

    // 5. Keluarkan satu mahasiswa dari kelas (master mahasiswa tetap utuh)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/angkatan-kelas/{$ak->id}/mahasiswa/{$firstEnrollmentId}")
        ->assertOk();

    $this->assertDatabaseMissing('enrollment_mahasiswa_angkatan_kelas', ['id' => $firstEnrollmentId]);
    $this->assertDatabaseHas('data_mahasiswa', ['nim' => 43326001]);
});
