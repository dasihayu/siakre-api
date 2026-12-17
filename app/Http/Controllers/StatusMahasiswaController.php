<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\EnrollmentKelas;
use App\Models\StatusMahasiswa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StatusMahasiswaController extends Controller
{
    public function index(Request $request)
    {
        $query = StatusMahasiswa::with([
            'enrollment.angkatanKelas.tahunAkademik',
            'enrollment.angkatanKelas.kelas',
            'enrollment.angkatanKelas.angkatan',
        ]);

        if ($request->filled('id_enrollment_mahasiswa_angkatan_kelas')) {
            $query->where('id_enrollment_mahasiswa_angkatan_kelas', $request->query('id_enrollment_mahasiswa_angkatan_kelas'));
        }

        if ($request->filled('id_mahasiswa')) {
            $mahasiswaId = (int) $request->query('id_mahasiswa');
            $query->whereHas('enrollment', fn ($q) => $q->where('id_mahasiswa', $mahasiswaId));
        }

        if ($request->filled('tahun_akademik_id')) {
            $taId = (int) $request->query('tahun_akademik_id');
            $query->whereHas('enrollment.angkatanKelas', fn ($q) => $q->where('tahun_akademik_id', $taId));
        }

        $data = $query->get()->map(fn (StatusMahasiswa $s) => $this->appendAcademicContext($s));

        return ApiResponse::success($data, 'Berhasil mengambil data Status Mahasiswa');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'id_enrollment_mahasiswa_angkatan_kelas' => 'required|exists:enrollment_mahasiswa_angkatan_kelas,id',
            'status' => 'required|string',
            'keterangan' => 'nullable|string|max:255',
        ]);

        $status = DB::transaction(function () use ($validated): StatusMahasiswa {
            $created = StatusMahasiswa::create([
                'id_enrollment_mahasiswa_angkatan_kelas' => (int) $validated['id_enrollment_mahasiswa_angkatan_kelas'],
                'status' => $validated['status'],
            ]);

            $enrollment = EnrollmentKelas::with(['angkatanKelas.tahunAkademik', 'angkatanKelas.kelas', 'mahasiswa'])
                ->find($validated['id_enrollment_mahasiswa_angkatan_kelas']);

            if ($enrollment && $enrollment->angkatanKelas) {
                $taId = $enrollment->angkatanKelas->tahun_akademik_id;
                if ($taId) {
                    DB::table('riwayat_status_mahasiswa')->insert([
                        'id_mahasiswa' => $enrollment->id_mahasiswa,
                        'id_status' => $created->id,
                        'id_tahun_akademik' => $taId,
                        'keterangan' => $validated['keterangan'] ?? ('Status '.$validated['status'].' di kelas '.($enrollment->angkatanKelas->kelas?->kelas ?? '-')),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if ($enrollment->mahasiswa) {
                    $enrollment->mahasiswa->update(['id_status_terkini' => $created->id]);
                }
            }

            return $created;
        });

        $status->load([
            'enrollment.angkatanKelas.tahunAkademik',
            'enrollment.angkatanKelas.kelas',
            'enrollment.angkatanKelas.angkatan',
        ]);

        return ApiResponse::success($this->appendAcademicContext($status), 'Data Status Mahasiswa berhasil ditambahkan', 201);
    }

    public function show(string $id)
    {
        $status = StatusMahasiswa::with([
            'enrollment.angkatanKelas.tahunAkademik',
            'enrollment.angkatanKelas.kelas',
            'enrollment.angkatanKelas.angkatan',
        ])->find($id);

        if (! $status) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        return ApiResponse::success($this->appendAcademicContext($status), 'Berhasil mengambil detail data Status Mahasiswa');
    }

    public function update(Request $request, string $id)
    {
        $status = StatusMahasiswa::find($id);

        if (! $status) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'id_enrollment_mahasiswa_angkatan_kelas' => 'required|exists:enrollment_mahasiswa_angkatan_kelas,id',
            'status' => 'required|string',
        ]);

        $status->update([
            'id_enrollment_mahasiswa_angkatan_kelas' => (int) $validated['id_enrollment_mahasiswa_angkatan_kelas'],
            'status' => $validated['status'],
        ]);

        $status->load([
            'enrollment.angkatanKelas.tahunAkademik',
            'enrollment.angkatanKelas.kelas',
            'enrollment.angkatanKelas.angkatan',
        ]);

        return ApiResponse::success($this->appendAcademicContext($status), 'Data Status Mahasiswa berhasil diupdate');
    }

    public function destroy(string $id)
    {
        $status = StatusMahasiswa::find($id);

        if (! $status) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        DB::transaction(function () use ($status): void {
            DB::table('data_mahasiswa')
                ->where('id_status_terkini', $status->id)
                ->update(['id_status_terkini' => null]);

            DB::table('riwayat_status_mahasiswa')
                ->where('id_status', $status->id)
                ->delete();

            $status->delete();
        });

        return ApiResponse::success(null, 'Data berhasil dihapus');
    }

    protected function appendAcademicContext(StatusMahasiswa $status): StatusMahasiswa
    {
        $ak = $status->enrollment?->angkatanKelas;
        $ta = $ak?->tahunAkademik;

        $status->setAttribute('tahun_akademik_id', $ta?->id);
        $status->setAttribute('tahun_akademik', $ta ? [
            'id' => $ta->id,
            'tahun' => $ta->tahun,
            'semester' => $ta->semester,
            'nama_tahun_akademik' => $ta->nama_tahun_akademik,
            'is_active' => (bool) $ta->is_active,
        ] : null);
        $status->setAttribute('semester', $ta?->semester);
        $status->setAttribute('kelas', $ak?->kelas?->kelas);
        $status->setAttribute('angkatan', $ak?->angkatan?->angkatan);

        return $status;
    }
}
