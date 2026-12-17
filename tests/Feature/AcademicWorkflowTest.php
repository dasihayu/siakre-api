<?php

use App\Enums\UserRole;
use App\Models\Angkatan;
use App\Models\AngkatanKelas;
use App\Models\EnrollmentKelas;
use App\Models\Kelas;
use App\Models\Kurikulum;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use App\Models\Prodi;
use App\Models\SemesterKurikulum;
use App\Models\StatusMahasiswa;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function tokenFor(User $user): string
{
    return auth('api')->login($user);
}

function makeAdminToken(): array
{
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);

    return [$admin, tokenFor($admin)];
}

test('step 1-3: can create curriculum, manage semesters under curriculum, and create courses under semester', function () {
    [, $token] = makeAdminToken();

    $prodi = Prodi::create([
        'kode_prodi' => 'PR-WF1',
        'nama_prodi' => 'Teknologi Rekayasa Komputer',
        'akreditasi' => 'Unggul',
    ]);

    // 1. Bikin 2 kurikulum berbeda
    $kurikulum2024 = Kurikulum::create([
        'id_prodi' => $prodi->id,
        'nama_kurikulum' => 'Kurikulum 2024',
        'tahun_mulai' => 2024,
        'berlaku_sampai' => 2028,
        'sk_kurikulum' => 'SK-2024',
    ]);

    $kurikulum2026 = Kurikulum::create([
        'id_prodi' => $prodi->id,
        'nama_kurikulum' => 'Kurikulum 2026',
        'tahun_mulai' => 2026,
        'berlaku_sampai' => 2030,
        'sk_kurikulum' => 'SK-2026',
    ]);

    // 2. Bikin semester di bawah kurikulum (satuan & batch)
    $sem1Res = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/kurikulum/{$kurikulum2024->id}/semester", [
            'nomor_semester' => 1,
            'nama_semester' => 'Semester 1 Dasar',
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.nomor_semester', 1)
        ->assertJsonPath('data.nama_semester', 'Semester 1 Dasar');

    $sem1Id = $sem1Res->json('data.id');

    // Duplikasi semester pada kurikulum yang sama ditolak
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/kurikulum/{$kurikulum2024->id}/semester", [
            'nomor_semester' => 1,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nomor_semester']);

    // Batch generate semester 1..4 pada kurikulum 2026
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/kurikulum/{$kurikulum2026->id}/semester", [
            'jumlah_semester' => 4,
        ])
        ->assertStatus(201);

    expect(SemesterKurikulum::where('id_kurikulum', $kurikulum2026->id)->count())->toBe(4);
    $k26Sem1 = SemesterKurikulum::where('id_kurikulum', $kurikulum2026->id)->where('nomor_semester', 1)->firstOrFail();

    // 3. Bikin mata kuliah di bawah semester
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/kurikulum/{$kurikulum2024->id}/semester/{$sem1Id}/mata-kuliah", [
            'kode_mata_kuliah' => 'TRK-101',
            'nama_mata_kuliah' => 'Algoritma Pemrograman',
            'sks' => 3,
            'jenis' => 'Wajib',
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.semester', 1)
        ->assertJsonPath('data.semester_kurikulum_id', $sem1Id);

    // Kode MK yang sama BOLEH dipakai di kurikulum berbeda
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/kurikulum/{$kurikulum2026->id}/semester/{$k26Sem1->id}/mata-kuliah", [
            'kode_mata_kuliah' => 'TRK-101',
            'nama_mata_kuliah' => 'Algoritma & Pemrograman AI',
            'sks' => 3,
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.id_kurikulum', $kurikulum2026->id);

    // Kode MK sama di kurikulum yang sama tetap ditolak
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/kurikulum/{$kurikulum2024->id}/semester/{$sem1Id}/mata-kuliah", [
            'kode_mata_kuliah' => 'TRK-101',
            'nama_mata_kuliah' => 'Duplikat MK',
            'sks' => 2,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['kode_mata_kuliah']);

    // Tidak boleh hapus semester yang masih punya mata kuliah
    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/kurikulum/{$kurikulum2024->id}/semester/{$sem1Id}")
        ->assertStatus(400);

    // List semester kurikulum mengembalikan jumlah MK dan total SKS
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/kurikulum/{$kurikulum2024->id}/semester")
        ->assertOk()
        ->assertJsonPath('data.0.jumlah_mata_kuliah', 1)
        ->assertJsonPath('data.0.total_sks', 3);
});

test('step 4-5: different cohorts can have different curriculums and parallel classes or semesters can have different lecturers', function () {
    [, $token] = makeAdminToken();

    $prodi = Prodi::create(['kode_prodi' => 'PR-WF2', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $kur2025 = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'Kurikulum 2025', 'berlaku_sampai' => 2029, 'sk_kurikulum' => 'SK-25']);
    $kur2026 = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'Kurikulum 2026', 'berlaku_sampai' => 2030, 'sk_kurikulum' => 'SK-26']);

    $mkKur25 = MataKuliah::create(['id_kurikulum' => $kur2025->id, 'kode_mata_kuliah' => 'MK-01', 'nama_mata_kuliah' => 'Basis Data', 'sks' => 3, 'semester' => 1]);
    $mkKur26A = MataKuliah::create(['id_kurikulum' => $kur2026->id, 'kode_mata_kuliah' => 'MK-01', 'nama_mata_kuliah' => 'Basis Data Modern', 'sks' => 3, 'semester' => 1]);
    $mkKur26B = MataKuliah::create(['id_kurikulum' => $kur2026->id, 'kode_mata_kuliah' => 'MK-02', 'nama_mata_kuliah' => 'Jaringan Dasar', 'sks' => 3, 'semester' => 1]);

    $angkatan2025 = Angkatan::create(['angkatan' => 2025]);
    $angkatan2026 = Angkatan::create(['angkatan' => 2026]);

    // 4. Assign angkatan ke kurikulum berbeda
    $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/angkatan/{$angkatan2025->id}/kurikulum", ['id_kurikulum' => $kur2025->id])
        ->assertOk()
        ->assertJsonPath('data.angkatan.id_kurikulum', $kur2025->id);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/angkatan/{$angkatan2026->id}/kurikulum", ['id_kurikulum' => $kur2026->id])
        ->assertOk()
        ->assertJsonPath('data.angkatan.id_kurikulum', $kur2026->id);

    $taGanjil = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $taGenap = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Genap', 'is_active' => false]);

    $kelas1A = Kelas::create(['kelas' => 'TI-1A']);
    $kelas1B = Kelas::create(['kelas' => 'TI-1B']);

    // Buat angkatan_kelas (otomatis mewarisi id_kurikulum angkatan)
    $ak1ARes = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/angkatan-kelas', [
            'kelas_id' => $kelas1A->id,
            'angkatan_id' => $angkatan2026->id,
            'prodi_id' => $prodi->id,
            'tahun_akademik_id' => $taGanjil->id,
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.effective_kurikulum_id', $kur2026->id)
        ->assertJsonPath('data.semester_ke', 1)
        ->assertJsonPath('data.tingkat', 1);

    $ak1BRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/angkatan-kelas', [
            'kelas_id' => $kelas1B->id,
            'angkatan_id' => $angkatan2026->id,
            'prodi_id' => $prodi->id,
            'tahun_akademik_id' => $taGanjil->id,
        ])
        ->assertStatus(201);

    $ak1AGenapRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/angkatan-kelas', [
            'kelas_id' => $kelas1A->id,
            'angkatan_id' => $angkatan2026->id,
            'prodi_id' => $prodi->id,
            'tahun_akademik_id' => $taGenap->id,
        ])
        ->assertStatus(201);

    $ak1AId = $ak1ARes->json('data.id');
    $ak1BId = $ak1BRes->json('data.id');
    $ak1AGenapId = $ak1AGenapRes->json('data.id');

    $dosenA = User::factory()->create(['role' => UserRole::DOSEN, 'name' => 'Dosen A']);
    $dosenB = User::factory()->create(['role' => UserRole::DOSEN, 'name' => 'Dosen B']);
    $dosenC = User::factory()->create(['role' => UserRole::DOSEN, 'name' => 'Dosen C']);

    // Menugaskan MK dari kurikulum lain ke kelas angkatan 2026 ditolak (validasi kurikulum)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/angkatan-kelas/{$ak1AId}/mata-kuliah", [
            'mata_kuliah_id' => $mkKur25->id,
            'dosen_id' => $dosenA->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['mata_kuliah_id']);

    // 5a. Karena assign kelas ke angkatan otomatis men-enroll MK semester berjalan dari kurikulum angkatan,
    // MK-01 & MK-02 sudah otomatis terdaftar di TI-1A dan TI-1B (tinggal assign dosen per kelas!)
    $mkAk1AObj = MataKuliahAngkatanKelas::where('angkatan_kelas_id', $ak1AId)
        ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mkKur26A->id))
        ->firstOrFail();
    $mkAk1BObj = MataKuliahAngkatanKelas::where('angkatan_kelas_id', $ak1BId)
        ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mkKur26A->id))
        ->firstOrFail();
    $mkAk1AMk2Obj = MataKuliahAngkatanKelas::where('angkatan_kelas_id', $ak1AId)
        ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mkKur26B->id))
        ->firstOrFail();

    // 1 angkatan & kurikulum sama, matkul sama (MK-01), beda kelas -> dosen beda (TI-1A: Dosen A, TI-1B: Dosen B)
    $mkAk1A = $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/mata-kuliah-angkatan-kelas/{$mkAk1AObj->id}/dosen", [
            'dosen_id' => $dosenA->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.dosen_id', $dosenA->id);

    $mkAk1B = $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/mata-kuliah-angkatan-kelas/{$mkAk1BObj->id}/dosen", [
            'dosen_id' => $dosenB->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.dosen_id', $dosenB->id);

    // Kedua kelas berbagi enrollment_mata_kuliah yang sama untuk TA Ganjil, tapi dosen berbeda per kelas
    expect($mkAk1A->json('data.enrollment_mata_kuliah_id'))
        ->toBe($mkAk1B->json('data.enrollment_mata_kuliah_id'));

    // 5b. 1 dosen bisa mengampu > 1 mata kuliah (Dosen A juga mengampu MK-02 di TI-1A)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/mata-kuliah-angkatan-kelas/{$mkAk1AMk2Obj->id}/dosen", [
            'dosen_id' => $dosenA->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.dosen_id', $dosenA->id);

    // 5c. MK sama di semester berbeda (Genap) bisa memiliki dosen berbeda (Dosen C)
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/angkatan-kelas/{$ak1AGenapId}/mata-kuliah", [
            'mata_kuliah_id' => $mkKur26A->id,
            'dosen_id' => $dosenC->id,
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.dosen_id', $dosenC->id);

    // Update dosen khusus kelas TI-1B via PATCH tidak menimpa dosen kelas TI-1A
    $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/mata-kuliah-angkatan-kelas/{$mkAk1BObj->id}/dosen", [
            'dosen_id' => $dosenC->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.dosen_id', $dosenC->id);

    expect(MataKuliahAngkatanKelas::find($mkAk1AObj->id)?->dosen_id)->toBe($dosenA->id);

    // Endpoint /api/dosen/{id}/mata-kuliah hanya mengembalikan kelas yang diampu dosen tsb (Dosen A punya 2 MK)
    $dosenAMkRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/dosen/{$dosenA->id}/mata-kuliah")
        ->assertOk();

    expect($dosenAMkRes->json('data'))->toHaveCount(2);
});

test('step 6: lecturer can view class roster and input grades only for their assigned class-course', function () {
    [$admin, $adminToken] = makeAdminToken();

    $prodi = Prodi::create(['kode_prodi' => 'PR-WF3', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $kur = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'K26', 'berlaku_sampai' => 2030, 'sk_kurikulum' => 'SK-K26']);
    $mk = MataKuliah::create(['id_kurikulum' => $kur->id, 'kode_mata_kuliah' => 'MK-NILAI', 'nama_mata_kuliah' => 'Pemrograman Web', 'sks' => 3, 'semester' => 1]);
    $ta = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $angkatan = Angkatan::create(['angkatan' => 2026, 'id_kurikulum' => $kur->id]);

    $kelasA = Kelas::create(['kelas' => 'TI-1A']);
    $kelasB = Kelas::create(['kelas' => 'TI-1B']);

    $akA = AngkatanKelas::create(['kelas_id' => $kelasA->id, 'angkatan_id' => $angkatan->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id, 'id_kurikulum' => $kur->id]);
    $akB = AngkatanKelas::create(['kelas_id' => $kelasB->id, 'angkatan_id' => $angkatan->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id, 'id_kurikulum' => $kur->id]);

    $mhsA = Mahasiswa::create(['nim' => 43326001, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Budi', 'tahun_masuk' => 2026, 'jenis_pendaftaran' => 'baru']);
    $mhsB = Mahasiswa::create(['nim' => 43326002, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Siti', 'tahun_masuk' => 2026, 'jenis_pendaftaran' => 'baru']);

    EnrollmentKelas::create(['id_mahasiswa' => $mhsA->id, 'angkatan_kelas_id' => $akA->id, 'prodi_id' => $prodi->id]);
    EnrollmentKelas::create(['id_mahasiswa' => $mhsB->id, 'angkatan_kelas_id' => $akB->id, 'prodi_id' => $prodi->id]);

    $dosenA = User::factory()->create(['role' => UserRole::DOSEN, 'name' => 'Dosen A']);
    $dosenB = User::factory()->create(['role' => UserRole::DOSEN, 'name' => 'Dosen B']);

    $mkAkAId = $this->withHeader('Authorization', "Bearer {$adminToken}")
        ->postJson("/api/angkatan-kelas/{$akA->id}/mata-kuliah", ['mata_kuliah_id' => $mk->id, 'dosen_id' => $dosenA->id])
        ->assertStatus(201)
        ->json('data.id');

    $mkAkBId = $this->withHeader('Authorization', "Bearer {$adminToken}")
        ->postJson("/api/angkatan-kelas/{$akB->id}/mata-kuliah", ['mata_kuliah_id' => $mk->id, 'dosen_id' => $dosenB->id])
        ->assertStatus(201)
        ->json('data.id');

    // Dosen A bisa melihat daftar mahasiswa kelas TI-1A untuk input nilai
    $dosenAToken = tokenFor($dosenA);
    $this->withHeader('Authorization', "Bearer {$dosenAToken}")
        ->getJson("/api/mata-kuliah-angkatan-kelas/{$mkAkAId}/nilai")
        ->assertOk()
        ->assertJsonPath('data.total_mahasiswa', 1)
        ->assertJsonPath('data.mahasiswa.0.mahasiswa_id', $mhsA->id)
        ->assertJsonPath('data.mahasiswa.0.nilai_id', null);

    // Dosen A berhasil input nilai batch di kelasnya sendiri (TI-1A)
    $this->withHeader('Authorization', "Bearer {$dosenAToken}")
        ->postJson('/api/nilai-mahasiswa/batch', [
            'mata_kuliah_angkatan_kelas_id' => $mkAkAId,
            'nilai' => [
                ['mahasiswa_id' => $mhsA->id, 'nilai_angka' => 88],
            ],
        ])
        ->assertStatus(201);

    // Dosen A DITOLAK (403) saat mencoba input nilai di kelas Dosen B (TI-1B)
    $this->withHeader('Authorization', "Bearer {$dosenAToken}")
        ->postJson('/api/nilai-mahasiswa', [
            'mata_kuliah_angkatan_kelas_id' => $mkAkBId,
            'mahasiswa_id' => $mhsB->id,
            'nilai_angka' => 90,
        ])
        ->assertStatus(403);

    $this->withHeader('Authorization', "Bearer {$dosenAToken}")
        ->postJson('/api/nilai-mahasiswa/batch', [
            'mata_kuliah_angkatan_kelas_id' => $mkAkBId,
            'nilai' => [
                ['mahasiswa_id' => $mhsB->id, 'nilai_angka' => 90],
            ],
        ])
        ->assertStatus(403);

    // Administrator tetap bisa menginput nilai untuk kelas mana pun
    $adminToken = tokenFor($admin);
    $this->withHeader('Authorization', "Bearer {$adminToken}")
        ->postJson('/api/nilai-mahasiswa', [
            'mata_kuliah_angkatan_kelas_id' => $mkAkBId,
            'mahasiswa_id' => $mhsB->id,
            'nilai_angka' => 78,
        ])
        ->assertStatus(201);

    $nilaiB = NilaiMahasiswa::where('mata_kuliah_angkatan_kelas_id', $mkAkBId)->firstOrFail();

    // Dosen A tidak bisa mengubah atau menghapus nilai milik kelas Dosen B
    $dosenAToken = tokenFor($dosenA);
    $this->withHeader('Authorization', "Bearer {$dosenAToken}")
        ->putJson("/api/nilai-mahasiswa/{$nilaiB->id}", ['nilai_angka' => 100])
        ->assertStatus(403);

    $this->withHeader('Authorization', "Bearer {$dosenAToken}")
        ->deleteJson("/api/nilai-mahasiswa/{$nilaiB->id}")
        ->assertStatus(403);
});

test('step 7: automatic level progression promotes cohorts across semesters, upgrades class level names, skips graduated/maxed students, and is idempotent', function () {
    [, $token] = makeAdminToken();

    $prodi = Prodi::create(['kode_prodi' => 'PR-WF4', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $kur2025 = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'Kurikulum Lama 2025', 'berlaku_sampai' => 2029, 'sk_kurikulum' => 'SK-L25']);
    $kur2026 = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'Kurikulum Baru 2026', 'berlaku_sampai' => 2030, 'sk_kurikulum' => 'SK-B26']);

    // Kurikulum 2026: Sem 1, Sem 2, Sem 3 (maks 8 via semester 8)
    for ($s = 1; $s <= 8; $s++) {
        SemesterKurikulum::create(['id_kurikulum' => $kur2026->id, 'nomor_semester' => $s, 'nama_semester' => "Semester {$s}"]);
        SemesterKurikulum::create(['id_kurikulum' => $kur2025->id, 'nomor_semester' => $s, 'nama_semester' => "Semester {$s}"]);
    }

    $mk26Sem2 = MataKuliah::create(['id_kurikulum' => $kur2026->id, 'kode_mata_kuliah' => 'K26-201', 'nama_mata_kuliah' => 'Struktur Data K26', 'sks' => 3, 'semester' => 2]);
    $mk26Sem3 = MataKuliah::create(['id_kurikulum' => $kur2026->id, 'kode_mata_kuliah' => 'K26-301', 'nama_mata_kuliah' => 'Web Lanjut K26', 'sks' => 3, 'semester' => 3]);
    $mk25Sem4 = MataKuliah::create(['id_kurikulum' => $kur2025->id, 'kode_mata_kuliah' => 'K25-401', 'nama_mata_kuliah' => 'Machine Learning K25', 'sks' => 3, 'semester' => 4]);

    $angkatan2026 = Angkatan::create(['angkatan' => 2026, 'id_kurikulum' => $kur2026->id]);
    $angkatan2025 = Angkatan::create(['angkatan' => 2025, 'id_kurikulum' => $kur2025->id]);
    $angkatan2023 = Angkatan::create(['angkatan' => 2023, 'id_kurikulum' => $kur2025->id]); // 2026/2027 Ganjil = Sem 7, Genap = Sem 8, 2027/2028 Ganjil = Sem 9 (skip!)

    $ta26Ganjil = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $ta26Genap = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Genap', 'is_active' => false]);

    $kelas1A = Kelas::create(['kelas' => 'TI-1A']);
    $kelas2A = Kelas::create(['kelas' => 'TI-2A']);
    $kelas4A = Kelas::create(['kelas' => 'TI-4A']);

    $ak26 = AngkatanKelas::create(['kelas_id' => $kelas1A->id, 'angkatan_id' => $angkatan2026->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta26Ganjil->id, 'id_kurikulum' => $kur2026->id]);
    $ak25 = AngkatanKelas::create(['kelas_id' => $kelas2A->id, 'angkatan_id' => $angkatan2025->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta26Ganjil->id, 'id_kurikulum' => $kur2025->id]);
    $ak23 = AngkatanKelas::create(['kelas_id' => $kelas4A->id, 'angkatan_id' => $angkatan2023->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta26Ganjil->id, 'id_kurikulum' => $kur2025->id]);

    $mhsAktif = Mahasiswa::create(['nim' => 43326101, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Aktif', 'tahun_masuk' => 2026, 'jenis_pendaftaran' => 'baru']);
    $mhsDO = Mahasiswa::create(['nim' => 43326102, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Keluar', 'tahun_masuk' => 2026, 'jenis_pendaftaran' => 'baru']);
    $mhsLulus = Mahasiswa::create(['nim' => 43326103, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Lulus', 'tahun_masuk' => 2026, 'jenis_pendaftaran' => 'baru', 'tanggal_kelulusan' => '2026-12-01']);

    $mhsTingkat4Aktif = Mahasiswa::create(['nim' => 43323001, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Tingkat 4 Aktif', 'tahun_masuk' => 2023, 'jenis_pendaftaran' => 'baru']);
    $mhsTingkat4DO = Mahasiswa::create(['nim' => 43323002, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Tingkat 4 DO', 'tahun_masuk' => 2023, 'jenis_pendaftaran' => 'baru']);

    $enAktif = EnrollmentKelas::create(['id_mahasiswa' => $mhsAktif->id, 'angkatan_kelas_id' => $ak26->id, 'prodi_id' => $prodi->id]);
    $enDO = EnrollmentKelas::create(['id_mahasiswa' => $mhsDO->id, 'angkatan_kelas_id' => $ak26->id, 'prodi_id' => $prodi->id]);
    EnrollmentKelas::create(['id_mahasiswa' => $mhsLulus->id, 'angkatan_kelas_id' => $ak26->id, 'prodi_id' => $prodi->id]);

    $enT4Aktif = EnrollmentKelas::create(['id_mahasiswa' => $mhsTingkat4Aktif->id, 'angkatan_kelas_id' => $ak23->id, 'prodi_id' => $prodi->id]);
    $enT4DO = EnrollmentKelas::create(['id_mahasiswa' => $mhsTingkat4DO->id, 'angkatan_kelas_id' => $ak23->id, 'prodi_id' => $prodi->id]);

    StatusMahasiswa::create(['id_enrollment_mahasiswa_angkatan_kelas' => $enAktif->id, 'status' => 'Aktif']);
    StatusMahasiswa::create(['id_enrollment_mahasiswa_angkatan_kelas' => $enDO->id, 'status' => 'Drop Out']);
    StatusMahasiswa::create(['id_enrollment_mahasiswa_angkatan_kelas' => $enT4Aktif->id, 'status' => 'Aktif']);
    StatusMahasiswa::create(['id_enrollment_mahasiswa_angkatan_kelas' => $enT4DO->id, 'status' => 'Drop Out']);

    // Preview (dry-run) tidak menulis data ke DB
    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/tahun-akademik/{$ta26Genap->id}/preview-naik-tingkat")
        ->assertOk()
        ->assertJsonPath('data.dry_run', true)
        ->assertJsonPath('data.kelas_diproses', 3)
        ->assertJsonPath('data.mahasiswa_dipromosikan', 2)
        ->assertJsonPath('data.mahasiswa_dilewati', 3);

    expect(AngkatanKelas::where('tahun_akademik_id', $ta26Genap->id)->count())->toBe(0);

    // 7a. Promosi Ganjil -> Genap (2026/2027 Ganjil -> 2026/2027 Genap)
    // Angkatan 2026: Sem 1 -> Sem 2 (tetap TI-1A), dapat MK Sem 2 Kurikulum 2026
    // Angkatan 2025: Sem 3 -> Sem 4 (tetap TI-2A), dapat MK Sem 4 Kurikulum 2025
    // Angkatan 2023: Sem 7 -> Sem 8 (tetap TI-4A), 1 mahasiswa aktif ikut naik ke Sem 8
    $promoGenap = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/tahun-akademik/{$ta26Genap->id}/naik-tingkat", [
            'activate_target' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.kelas_dibuat', 3)
        ->assertJsonPath('data.mahasiswa_dipromosikan', 2)
        ->assertJsonPath('data.mahasiswa_dilewati', 3)
        ->assertJsonPath('data.mahasiswa_diluluskan', 0)
        ->assertJsonPath('data.mata_kuliah_ditawarkan', 2);

    expect(TahunAkademik::find($ta26Genap->id)?->is_active)->toBeTrue();

    // Verifikasi idempotensi: dijalankan ulang tidak menduplikasi kelas / mahasiswa / MK
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/tahun-akademik/{$ta26Genap->id}/naik-tingkat")
        ->assertOk()
        ->assertJsonPath('data.kelas_dibuat', 0)
        ->assertJsonPath('data.mahasiswa_dipromosikan', 0)
        ->assertJsonPath('data.mata_kuliah_ditawarkan', 0);

    $ak26Genap = AngkatanKelas::where('tahun_akademik_id', $ta26Genap->id)
        ->where('angkatan_id', $angkatan2026->id)
        ->firstOrFail();

    expect($ak26Genap->kelas->kelas)->toBe('TI-1A');
    expect(EnrollmentKelas::where('angkatan_kelas_id', $ak26Genap->id)->pluck('id_mahasiswa')->all())
        ->toBe([$mhsAktif->id]);

    $ak25Genap = AngkatanKelas::where('tahun_akademik_id', $ta26Genap->id)
        ->where('angkatan_id', $angkatan2025->id)
        ->firstOrFail();

    expect(
        MataKuliahAngkatanKelas::where('angkatan_kelas_id', $ak26Genap->id)
            ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mk26Sem2->id))
            ->exists()
    )->toBeTrue();

    expect(
        MataKuliahAngkatanKelas::where('angkatan_kelas_id', $ak25Genap->id)
            ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mk25Sem4->id))
            ->exists()
    )->toBeTrue();

    // 7b. Buka Tahun Akademik baru (2027/2028 Ganjil) dengan auto_naik_tingkat = true
    // Angkatan 2026: Sem 2 -> Sem 3, NAIK TINGKAT TI-1A -> TI-2A, dapat MK Sem 3 Kurikulum 2026
    // Angkatan 2025: Sem 4 -> Sem 5, NAIK TINGKAT TI-2A -> TI-3A (otomatis dibuatkan master kelas TI-3A)
    // Angkatan 2023: Sem 8 -> Sem 9 (melewati max 8 -> mahasiswa aktif otomatis DILULUSKAN!)
    $ta27Res = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/tahun-akademik', [
            'tahun' => '2027/2028',
            'semester' => 'Ganjil',
            'is_active' => true,
            'auto_naik_tingkat' => true,
        ])
        ->assertStatus(201)
        ->assertJsonPath('data.kenaikan_tingkat.kelas_dibuat', 2)
        ->assertJsonPath('data.kenaikan_tingkat.mahasiswa_dipromosikan', 1)
        ->assertJsonPath('data.kenaikan_tingkat.mahasiswa_diluluskan', 1);

    $ta27Id = $ta27Res->json('data.id');
    expect($ta27Res->json('data.kenaikan_tingkat.kelas_dilewati'))->toHaveCount(1);
    expect($ta27Res->json('data.kenaikan_tingkat.kelas_dilewati.0.angkatan'))->toBe(2023);
    expect($ta27Res->json('data.kenaikan_tingkat.kelas_dilewati.0.status_aksi'))->toBe('diluluskan');
    expect($ta27Res->json('data.kenaikan_tingkat.kelas_diluluskan'))->toHaveCount(1);

    // Mahasiswa Tingkat 4 aktif kini otomatis berstatus Lulus, punya tanggal_kelulusan, dan masa_studi_bulan
    $mhsTingkat4Aktif->refresh();
    expect($mhsTingkat4Aktif->tanggal_kelulusan?->toDateString())->toBe('2027-08-25');
    expect($mhsTingkat4Aktif->masa_studi_bulan)->toBeGreaterThan(0);
    expect($mhsTingkat4Aktif->statusTerkini?->status)->toBe('Lulus');

    // Mahasiswa Tingkat 4 DO TIDAK ikut diluluskan
    $mhsTingkat4DO->refresh();
    expect($mhsTingkat4DO->tanggal_kelulusan)->toBeNull();

    // Mahasiswa lulus otomatis langsung muncul di endpoint /api/lulusan
    $lulusanRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/lulusan?angkatan=2023')
        ->assertOk();

    expect(collect($lulusanRes->json('data'))->pluck('nim')->all())->toContain(43323001);

    // Idempotensi ulang pada TA 2027/2028: mahasiswa yang sudah diluluskan tidak dihitung ulang
    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/tahun-akademik/{$ta27Id}/naik-tingkat")
        ->assertOk()
        ->assertJsonPath('data.mahasiswa_diluluskan', 0);

    $ak26Sem3 = AngkatanKelas::with('kelas')
        ->where('tahun_akademik_id', $ta27Id)
        ->where('angkatan_id', $angkatan2026->id)
        ->firstOrFail();

    expect($ak26Sem3->kelas->kelas)->toBe('TI-2A');
    expect(
        MataKuliahAngkatanKelas::where('angkatan_kelas_id', $ak26Sem3->id)
            ->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mk26Sem3->id))
            ->exists()
    )->toBeTrue();

    $ak25Sem5 = AngkatanKelas::with('kelas')
        ->where('tahun_akademik_id', $ta27Id)
        ->where('angkatan_id', $angkatan2025->id)
        ->firstOrFail();

    expect($ak25Sem5->kelas->kelas)->toBe('TI-3A');
});

test('angkatan exposes can_add_kelas only for latest unpromoted cohort and angkatan-kelas latest_only returns only latest term classes', function () {
    [, $token] = makeAdminToken();

    $prodi = Prodi::create(['kode_prodi' => 'PR-WF5', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $angkatan2022 = Angkatan::create(['angkatan' => 2022]);
    $angkatan2025 = Angkatan::create(['angkatan' => 2025]);
    $angkatan2026 = Angkatan::create(['angkatan' => 2026]);

    $ta25Ganjil = TahunAkademik::create(['tahun' => '2025/2026', 'semester' => 'Ganjil', 'is_active' => false]);
    $ta26Ganjil = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $ta26Genap = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Genap', 'is_active' => false]);

    $kelas1A = Kelas::create(['kelas' => 'TI-1A']);
    $kelas2A = Kelas::create(['kelas' => 'TI-2A']);

    // Angkatan 2025 punya riwayat TI-1A (2025/2026 Ganjil), aktif TI-2A (2026/2027 Ganjil), dan future TI-2A (2026/2027 Genap)
    AngkatanKelas::create(['kelas_id' => $kelas1A->id, 'angkatan_id' => $angkatan2025->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta25Ganjil->id]);
    AngkatanKelas::create(['kelas_id' => $kelas2A->id, 'angkatan_id' => $angkatan2025->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta26Ganjil->id]);
    AngkatanKelas::create(['kelas_id' => $kelas2A->id, 'angkatan_id' => $angkatan2025->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta26Genap->id]);

    // Angkatan 2026 terbaru di tingkat 1
    AngkatanKelas::create(['kelas_id' => $kelas1A->id, 'angkatan_id' => $angkatan2026->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta26Ganjil->id]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan/{$angkatan2022->id}")
        ->assertOk()
        ->assertJsonPath('data.semester_aktif', null)
        ->assertJsonPath('data.tingkat_aktif', null)
        ->assertJsonPath('data.is_lulus', true)
        ->assertJsonPath('data.status_angkatan', 'Lulus')
        ->assertJsonPath('data.can_add_kelas', false);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan/{$angkatan2025->id}")
        ->assertOk()
        ->assertJsonPath('data.semester_aktif', 3)
        ->assertJsonPath('data.tingkat_aktif', 2)
        ->assertJsonPath('data.is_lulus', false)
        ->assertJsonPath('data.status_angkatan', 'Aktif')
        ->assertJsonPath('data.is_angkatan_terbaru', false)
        ->assertJsonPath('data.can_add_kelas', false);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan/{$angkatan2026->id}")
        ->assertOk()
        ->assertJsonPath('data.tingkat_aktif', 1)
        ->assertJsonPath('data.is_angkatan_terbaru', true)
        ->assertJsonPath('data.can_add_kelas', true);

    $latestRes = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/angkatan-kelas?angkatan_id={$angkatan2025->id}&latest_only=1")
        ->assertOk();

    expect($latestRes->json('data'))->toHaveCount(1);
    expect($latestRes->json('data.0.kelas.kelas'))->toBe('TI-2A');
    expect($latestRes->json('data.0.tahun_akademik_id'))->toBe($ta26Ganjil->id);
});
