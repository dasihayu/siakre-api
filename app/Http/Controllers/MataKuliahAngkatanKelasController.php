<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\MataKuliahAngkatanKelas;
use Illuminate\Http\Request;

class MataKuliahAngkatanKelasController extends Controller
{
    public function index(Request $request)
    {
        $query = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah',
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
                    ->orWhereHas('enrollmentMataKuliah', fn ($emk) => $emk->where('dosen_id', $dosenId));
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

        $data = MataKuliahAngkatanKelas::create($validated);
        $data->load(['enrollmentMataKuliah.mataKuliah', 'angkatanKelas.kelas', 'dosen']);

        return ApiResponse::success($data, 'Berhasil menambahkan data', 201);
    }

    public function show(string $id)
    {
        $data = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah',
            'enrollmentMataKuliah.tahunAkademik',
            'enrollmentMataKuliah.dosen',
            'angkatanKelas.kelas',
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
