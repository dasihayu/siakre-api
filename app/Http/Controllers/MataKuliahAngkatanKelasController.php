<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\EnrollmentKelas;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use Illuminate\Http\Request;

class MataKuliahAngkatanKelasController extends Controller
{
    public function index(Request $request)
    {
        $query = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah.kurikulum',
            'enrollmentMataKuliah.mataKuliah.semesterKurikulum',
            'enrollmentMataKuliah.tahunAkademik',
            'enrollmentMataKuliah.dosen',
            'angkatanKelas.kelas',
            'angkatanKelas.angkatan',
            'angkatanKelas.prodi',
            'angkatanKelas.tahunAkademik',
            'dosen',
        ]);

        if ($request->filled('angkatan_kelas_id')) {
            $query->where('angkatan_kelas_id', $request->query('angkatan_kelas_id'));
        }

        if ($request->filled('enrollment_mata_kuliah_id')) {
            $query->where('enrollment_mata_kuliah_id', $request->query('enrollment_mata_kuliah_id'));
        }

        if ($request->filled('mata_kuliah_id')) {
            $mkId = $request->query('mata_kuliah_id');
            $query->whereHas('enrollmentMataKuliah', fn ($q) => $q->where('mata_kuliah_id', $mkId));
        }

        if ($request->filled('tahun_akademik_id')) {
            $taId = (int) $request->query('tahun_akademik_id');
            $query->whereHas('angkatanKelas', fn ($q) => $q->where('tahun_akademik_id', $taId));
        }

        if ($request->filled('dosen_id')) {
            $dosenId = (int) $request->query('dosen_id');
            $query->where(function ($q) use ($dosenId) {
                $q->where('dosen_id', $dosenId)
                    ->orWhere(function ($fallback) use ($dosenId) {
                        $fallback->whereNull('dosen_id')
                            ->whereHas('enrollmentMataKuliah', fn ($emk) => $emk->where('dosen_id', $dosenId));
                    });
            });
        }

        $data = $query->get();

        return ApiResponse::success($data, 'Berhasil mengambil data Mata Kuliah Angkatan Kelas');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'enrollment_mata_kuliah_id' => 'required|exists:enrollment_mata_kuliah,id',
            'angkatan_kelas_id' => 'required|exists:angkatan_kelas,id',
            'dosen_id' => 'nullable|integer|exists:users,id',
        ]);

        $duplicate = MataKuliahAngkatanKelas::where('enrollment_mata_kuliah_id', $validated['enrollment_mata_kuliah_id'])
            ->where('angkatan_kelas_id', $validated['angkatan_kelas_id'])
            ->exists();

        if ($duplicate) {
            return ApiResponse::validationError([
                'angkatan_kelas_id' => ['Penawaran mata kuliah tersebut sudah terdaftar pada kelas ini.'],
            ], 'Data sudah ada');
        }

        $data = MataKuliahAngkatanKelas::create($validated);
        $data->load(['enrollmentMataKuliah.mataKuliah', 'angkatanKelas.kelas', 'dosen']);

        return ApiResponse::success($data, 'Berhasil menambahkan data', 201);
    }

    public function show(string $id)
    {
        $data = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah.kurikulum',
            'enrollmentMataKuliah.tahunAkademik',
            'enrollmentMataKuliah.dosen',
            'angkatanKelas.kelas',
            'angkatanKelas.angkatan',
            'angkatanKelas.prodi',
            'dosen',
        ])->find($id);

        return $data ? ApiResponse::success($data, 'Berhasil mengambil detail data') : ApiResponse::error('Data tidak ditemukan', 404);
    }

    public function update(Request $request, string $id)
    {
        $data = MataKuliahAngkatanKelas::find($id);
        if (! $data) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'enrollment_mata_kuliah_id' => 'sometimes|required|exists:enrollment_mata_kuliah,id',
            'angkatan_kelas_id' => 'sometimes|required|exists:angkatan_kelas,id',
            'dosen_id' => 'nullable|integer|exists:users,id',
        ]);

        $data->update($validated);
        $data->load(['enrollmentMataKuliah.mataKuliah', 'angkatanKelas.kelas', 'dosen']);

        return ApiResponse::success($data, 'Berhasil mengupdate data');
    }

    /**
     * Memperbarui dosen pengampu khusus untuk satu penawaran mata kuliah di satu kelas
     * tanpa mengubah dosen pada kelas paralel lain.
     */
    public function updateDosen(Request $request, string $id)
    {
        $data = MataKuliahAngkatanKelas::find($id);
        if (! $data) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'dosen_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $data->update([
            'dosen_id' => $validated['dosen_id'] ?? null,
        ]);

        $data->load(['enrollmentMataKuliah.mataKuliah', 'angkatanKelas.kelas', 'dosen']);

        return ApiResponse::success($data, 'Dosen pengampu kelas berhasil diperbarui');
    }

    /**
     * Menampilkan daftar mahasiswa pada kelas & mata kuliah ini beserta nilai masing-masing
     * untuk memudahkan dosen menginput atau mengedit nilai per kelas per mata kuliah.
     */
    public function nilai(string $id)
    {
        $mkAk = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah.kurikulum',
            'enrollmentMataKuliah.tahunAkademik',
            'enrollmentMataKuliah.dosen',
            'angkatanKelas.kelas',
            'angkatanKelas.angkatan',
            'angkatanKelas.prodi',
            'angkatanKelas.tahunAkademik',
            'dosen',
        ])->find($id);

        if (! $mkAk) {
            return ApiResponse::error('Data Mata Kuliah Angkatan Kelas tidak ditemukan', 404);
        }

        $enrollments = EnrollmentKelas::with('mahasiswa')
            ->where('angkatan_kelas_id', $mkAk->angkatan_kelas_id)
            ->get();

        $gradesByMahasiswaId = NilaiMahasiswa::with('mahasiswa')
            ->where('mata_kuliah_angkatan_kelas_id', $mkAk->id)
            ->get()
            ->keyBy('mahasiswa_id');

        $daftarMahasiswa = [];
        $seenMahasiswaIds = [];

        foreach ($enrollments as $enrollment) {
            $mhs = $enrollment->mahasiswa;
            if (! $mhs) {
                continue;
            }

            $seenMahasiswaIds[$mhs->id] = true;
            $nilai = $gradesByMahasiswaId->get($mhs->id);

            $daftarMahasiswa[] = [
                'mahasiswa_id' => $mhs->id,
                'nim' => $mhs->nim,
                'nim_display' => $mhs->nim_display,
                'nama_mahasiswa' => $mhs->nama_mahasiswa,
                'nilai_id' => $nilai?->id,
                'nilai_angka' => $nilai?->nilai_angka,
                'nilai_huruf' => $nilai?->nilai_huruf,
                'bobot' => $nilai?->bobot,
                'link_nilai' => $nilai?->link_nilai,
                'link_evidence' => $nilai?->link_evidence,
            ];
        }

        foreach ($gradesByMahasiswaId as $mahasiswaId => $nilai) {
            if (isset($seenMahasiswaIds[$mahasiswaId]) || ! $nilai->mahasiswa) {
                continue;
            }

            $mhs = $nilai->mahasiswa;
            $daftarMahasiswa[] = [
                'mahasiswa_id' => $mhs->id,
                'nim' => $mhs->nim,
                'nim_display' => $mhs->nim_display,
                'nama_mahasiswa' => $mhs->nama_mahasiswa,
                'nilai_id' => $nilai->id,
                'nilai_angka' => $nilai->nilai_angka,
                'nilai_huruf' => $nilai->nilai_huruf,
                'bobot' => $nilai->bobot,
                'link_nilai' => $nilai->link_nilai,
                'link_evidence' => $nilai->link_evidence,
            ];
        }

        usort($daftarMahasiswa, fn (array $a, array $b) => ($a['nim'] <=> $b['nim']));

        $dosenObj = $mkAk->dosen ?? $mkAk->enrollmentMataKuliah?->dosen;
        $matkul = $mkAk->enrollmentMataKuliah?->mataKuliah;
        $ak = $mkAk->angkatanKelas;

        return ApiResponse::success([
            'mata_kuliah_angkatan_kelas_id' => $mkAk->id,
            'enrollment_mata_kuliah_id' => $mkAk->enrollment_mata_kuliah_id,
            'angkatan_kelas_id' => $mkAk->angkatan_kelas_id,
            'mata_kuliah' => $matkul,
            'kelas' => $ak?->kelas,
            'angkatan' => $ak?->angkatan,
            'prodi' => $ak?->prodi,
            'tahun_akademik' => $mkAk->enrollmentMataKuliah?->tahunAkademik ?? $ak?->tahunAkademik,
            'dosen_id' => $mkAk->effective_dosen_id,
            'nama_dosen' => $dosenObj?->name,
            'total_mahasiswa' => count($daftarMahasiswa),
            'total_nilai_terisi' => collect($daftarMahasiswa)->whereNotNull('nilai_id')->count(),
            'mahasiswa' => $daftarMahasiswa,
        ], 'Berhasil mengambil daftar mahasiswa dan nilai per kelas mata kuliah');
    }

    public function destroy(string $id)
    {
        $data = MataKuliahAngkatanKelas::find($id);
        if (! $data) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $data->delete();

        return ApiResponse::success(null, 'Berhasil menghapus data');
    }
}
