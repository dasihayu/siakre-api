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
use App\Models\NilaiMahasiswa;
use App\Models\Prodi;
use App\Models\StatusMahasiswa;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('authenticated user can list and create angkatan', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    Angkatan::create(['angkatan' => 2024]);

    // Test GET all angkatan
    $responseGet = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/angkatan');

    $responseGet->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'code',
            'message',
            'data',
        ]);

    // Test POST create angkatan
    $payload = ['angkatan' => 2026, 'jumlah_pendaftar' => 100];

    $responsePost = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/angkatan', $payload);

    $responsePost->assertStatus(201)
        ->assertJson([
            'success' => true,
            'message' => 'Angkatan berhasil ditambahkan',
        ]);

    // Assert database has the newly created angkatan
    $this->assertDatabaseHas('angkatan', [
        'angkatan' => 2026,
        'jumlah_pendaftar' => 100,
    ]);
});
test('authenticated user can update and delete angkatan', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $angkatan = Angkatan::create(['angkatan' => 2021]);

    // Test PUT update angkatan
    $responsePut = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/angkatan/{$angkatan->id}", ['angkatan' => 2022]);

    $responsePut->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Angkatan berhasil diperbarui',
        ]);

    $this->assertDatabaseHas('angkatan', ['id' => $angkatan->id, 'angkatan' => 2022]);

    // Test DELETE angkatan
    $responseDelete = $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/angkatan/{$angkatan->id}");

    $responseDelete->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Angkatan berhasil dihapus',
        ]);

    $this->assertDatabaseMissing('angkatan', ['id' => $angkatan->id]);
});

test('deleting angkatan cascades and deletes all related classes, students, enrollments, statuses, grades, activities, and achievements', function () {
    $user = User::factory()->create();
    $token = auth('api')->login($user);

    $prodi = Prodi::create(['kode_prodi' => 'PR-DEL', 'nama_prodi' => 'TRK', 'akreditasi' => 'Unggul']);
    $kurikulum = Kurikulum::create(['id_prodi' => $prodi->id, 'nama_kurikulum' => 'Kurikulum Del', 'berlaku_sampai' => 2030]);
    $mk = MataKuliah::create(['id_kurikulum' => $kurikulum->id, 'kode_mata_kuliah' => 'DEL-101', 'nama_mata_kuliah' => 'Algo', 'sks' => 3, 'semester' => 1]);
    $ta = TahunAkademik::create(['tahun' => '2026/2027', 'semester' => 'Ganjil', 'is_active' => true]);
    $kelas = Kelas::create(['kelas' => 'TI-1A']);

    $angkatan2026 = Angkatan::create(['angkatan' => 2026, 'id_kurikulum' => $kurikulum->id]);
    $angkatan2025 = Angkatan::create(['angkatan' => 2025, 'id_kurikulum' => $kurikulum->id]);

    $ak26 = AngkatanKelas::create(['kelas_id' => $kelas->id, 'angkatan_id' => $angkatan2026->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id]);
    $ak25 = AngkatanKelas::create(['kelas_id' => $kelas->id, 'angkatan_id' => $angkatan2025->id, 'prodi_id' => $prodi->id, 'tahun_akademik_id' => $ta->id]);

    $mhs26 = Mahasiswa::create(['nim' => 43326991, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Mhs 2026', 'tahun_masuk' => 2026, 'jenis_pendaftaran' => 'baru']);
    $mhs25 = Mahasiswa::create(['nim' => 43325991, 'id_prodi' => $prodi->id, 'nama_mahasiswa' => 'Mhs 2025', 'tahun_masuk' => 2025, 'jenis_pendaftaran' => 'baru']);

    $en26 = EnrollmentKelas::create(['id_mahasiswa' => $mhs26->id, 'angkatan_kelas_id' => $ak26->id, 'prodi_id' => $prodi->id]);
    $en25 = EnrollmentKelas::create(['id_mahasiswa' => $mhs25->id, 'angkatan_kelas_id' => $ak25->id, 'prodi_id' => $prodi->id]);

    $status26 = StatusMahasiswa::create(['id_enrollment_mahasiswa_angkatan_kelas' => $en26->id, 'status' => 'Aktif']);
    $mhs26->update(['id_status_terkini' => $status26->id]);
    DB::table('riwayat_status_mahasiswa')->insert([
        'id_mahasiswa' => $mhs26->id,
        'id_status' => $status26->id,
        'id_tahun_akademik' => $ta->id,
        'keterangan' => 'Aktif semester 1',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $enMk = EnrollmentMataKuliah::create(['mata_kuliah_id' => $mk->id, 'tahun_akademik_id' => $ta->id]);
    $mkAk26 = MataKuliahAngkatanKelas::create(['enrollment_mata_kuliah_id' => $enMk->id, 'angkatan_kelas_id' => $ak26->id]);
    NilaiMahasiswa::create([
        'mahasiswa_id' => $mhs26->id,
        'mata_kuliah_angkatan_kelas_id' => $mkAk26->id,
        'tahun_akademik_id' => $ta->id,
        'nilai_angka' => 88,
        'nilai_huruf' => 'A',
        'bobot' => 4.0,
    ]);

    $jenisPrestasiId = DB::table('jenis_prestasi')->insertGetId([
        'kode' => 'AKD-01',
        'nama' => 'Akademik',
        'kategori' => 'Akademik',
        'tingkat' => 'Nasional',
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $prestasiId = DB::table('prestasi_mahasiswa')->insertGetId([
        'id_mahasiswa' => $mhs26->id,
        'id_jenis_prestasi' => $jenisPrestasiId,
        'nama_aktivitas' => 'Juara 1',
        'tahun' => 2026,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('evidence_prestasi_mahasiswa')->insert([
        'id_prestasi_mahasiswa' => $prestasiId,
        'jenis_evidence' => 'Sertifikat',
        'judul' => 'Sertifikat Juara 1',
        'url' => 'https://example.com/sertifikat.pdf',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $kegiatanId = DB::table('kegiatan_mahasiswa')->insertGetId([
        'mahasiswa_id' => $mhs26->id,
        'tahun_akademik_id' => $ta->id,
        'nama_kegiatan' => 'Himpunan',
        'jenis_kegiatan' => 'Organisasi',
        'peran' => 'Ketua',
        'tingkat' => 'Internal',
        'tanggal_mulai' => '2026-09-01',
        'tanggal_selesai' => '2026-12-01',
        'penyelenggara' => 'Polines',
        'status_validasi' => 'Disetujui',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('evidence_kegiatan_mahasiswa')->insert([
        'id_kegiatan' => $kegiatanId,
        'jenis_evidence' => 'SK',
        'judul' => 'SK Himpunan',
        'url' => 'https://example.com/kegiatan.pdf',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/angkatan/{$angkatan2026->id}")
        ->assertOk()
        ->assertJsonPath('success', true);

    // Semua data Angkatan 2026 terhapus
    $this->assertDatabaseMissing('angkatan', ['id' => $angkatan2026->id]);
    $this->assertDatabaseMissing('angkatan_kelas', ['id' => $ak26->id]);
    $this->assertDatabaseMissing('enrollment_mahasiswa_angkatan_kelas', ['id' => $en26->id]);
    $this->assertDatabaseMissing('status_mahasiswa', ['id' => $status26->id]);
    $this->assertDatabaseMissing('riwayat_status_mahasiswa', ['id_mahasiswa' => $mhs26->id]);
    $this->assertDatabaseMissing('mata_kuliah_angkatan_kelas', ['id' => $mkAk26->id]);
    $this->assertDatabaseMissing('nilai_mahasiswa', ['mahasiswa_id' => $mhs26->id]);
    $this->assertDatabaseMissing('prestasi_mahasiswa', ['id' => $prestasiId]);
    $this->assertDatabaseMissing('evidence_prestasi_mahasiswa', ['id_prestasi_mahasiswa' => $prestasiId]);
    $this->assertDatabaseMissing('kegiatan_mahasiswa', ['id' => $kegiatanId]);
    $this->assertDatabaseMissing('evidence_kegiatan_mahasiswa', ['id_kegiatan' => $kegiatanId]);
    $this->assertDatabaseMissing('data_mahasiswa', ['id' => $mhs26->id]);

    // Data Angkatan 2025 tetap utuh
    $this->assertDatabaseHas('angkatan', ['id' => $angkatan2025->id]);
    $this->assertDatabaseHas('angkatan_kelas', ['id' => $ak25->id]);
    $this->assertDatabaseHas('enrollment_mahasiswa_angkatan_kelas', ['id' => $en25->id]);
    $this->assertDatabaseHas('data_mahasiswa', ['id' => $mhs25->id]);
});
