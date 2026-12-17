<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\MataKuliah;
use App\Models\SemesterKurikulum;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MataKuliahController extends Controller
{
    public function index(Request $request)
    {
        $query = MataKuliah::with(['kurikulum', 'semesterKurikulum']);

        $kurikulumId = $request->query('id_kurikulum') ?? $request->query('kurikulum_id');
        if ($kurikulumId !== null && $kurikulumId !== '') {
            $query->where('id_kurikulum', $kurikulumId);
        }

        if ($request->filled('semester_kurikulum_id')) {
            $query->where('semester_kurikulum_id', $request->query('semester_kurikulum_id'));
        }

        if ($request->filled('semester')) {
            $query->where('semester', (int) $request->query('semester'));
        }

        $data = $query->get();

        return ApiResponse::success($data, 'Berhasil mengambil data Mata Kuliah');
    }

    public function store(Request $request)
    {
        $semesterKurikulum = null;
        if ($request->filled('semester_kurikulum_id')) {
            $semesterKurikulum = SemesterKurikulum::find($request->input('semester_kurikulum_id'));
        }

        $resolvedKurikulumId = $request->input('id_kurikulum') ?? $semesterKurikulum?->id_kurikulum;

        $validated = $request->validate([
            'id_kurikulum' => [
                $semesterKurikulum ? 'nullable' : 'required',
                'exists:kurikulum,id',
            ],
            'semester_kurikulum_id' => ['nullable', 'exists:semester_kurikulum,id'],
            'kode_mata_kuliah' => [
                'required',
                'string',
                Rule::unique('mata_kuliah', 'kode_mata_kuliah')
                    ->where(fn ($q) => $q->where('id_kurikulum', $resolvedKurikulumId)),
            ],
            'nama_mata_kuliah' => ['required', 'string'],
            'sks' => ['required', 'integer', 'min:0'],
            'semester' => ['nullable', 'integer', 'between:1,14'],
            'jenis' => ['nullable', 'in:Wajib,Pilihan'],
            'sks_teori' => ['nullable', 'integer', 'min:0'],
            'sks_praktik' => ['nullable', 'integer', 'min:0'],
        ], [
            'kode_mata_kuliah.unique' => 'Kode Mata Kuliah Sudah Ada',
        ]);

        if ($semesterKurikulum) {
            if (! empty($validated['id_kurikulum']) && (int) $validated['id_kurikulum'] !== (int) $semesterKurikulum->id_kurikulum) {
                return ApiResponse::validationError([
                    'semester_kurikulum_id' => ['Semester kurikulum tidak sesuai dengan kurikulum yang dipilih.'],
                ], 'Validasi gagal');
            }

            $validated['id_kurikulum'] = $semesterKurikulum->id_kurikulum;
            $validated['semester'] = $semesterKurikulum->nomor_semester;
        } elseif (! empty($validated['semester'])) {
            $syncedSemester = SemesterKurikulum::firstOrCreate(
                [
                    'id_kurikulum' => (int) $validated['id_kurikulum'],
                    'nomor_semester' => (int) $validated['semester'],
                ],
                [
                    'nama_semester' => 'Semester '.(int) $validated['semester'],
                ]
            );
            $validated['semester_kurikulum_id'] = $syncedSemester->id;
        }

        $matkul = MataKuliah::create($validated);
        $matkul->load(['kurikulum', 'semesterKurikulum']);

        return ApiResponse::success($matkul, 'Data Mata Kuliah berhasil ditambahkan', 201);
    }

    public function show(string $id)
    {
        $matkul = MataKuliah::with(['kurikulum', 'semesterKurikulum'])->find($id);

        if (! $matkul) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        return ApiResponse::success($matkul, 'Berhasil mengambil detail data Mata Kuliah');
    }

    public function update(Request $request, string $id)
    {
        $matkul = MataKuliah::find($id);

        if (! $matkul) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $semesterKurikulum = null;
        if ($request->filled('semester_kurikulum_id')) {
            $semesterKurikulum = SemesterKurikulum::find($request->input('semester_kurikulum_id'));
        }

        $resolvedKurikulumId = $request->input('id_kurikulum') ?? $semesterKurikulum?->id_kurikulum ?? $matkul->id_kurikulum;

        $validated = $request->validate([
            'id_kurikulum' => [
                $semesterKurikulum ? 'nullable' : 'required',
                'exists:kurikulum,id',
            ],
            'semester_kurikulum_id' => ['nullable', 'exists:semester_kurikulum,id'],
            'kode_mata_kuliah' => [
                'required',
                'string',
                Rule::unique('mata_kuliah', 'kode_mata_kuliah')
                    ->where(fn ($q) => $q->where('id_kurikulum', $resolvedKurikulumId))
                    ->ignore($matkul->id),
            ],
            'nama_mata_kuliah' => ['required', 'string'],
            'sks' => ['required', 'integer', 'min:0'],
            'semester' => ['nullable', 'integer', 'between:1,14'],
            'jenis' => ['nullable', 'in:Wajib,Pilihan'],
            'sks_teori' => ['nullable', 'integer', 'min:0'],
            'sks_praktik' => ['nullable', 'integer', 'min:0'],
        ], [
            'kode_mata_kuliah.unique' => 'Kode Mata Kuliah Sudah Ada',
        ]);

        if ($semesterKurikulum) {
            if (! empty($validated['id_kurikulum']) && (int) $validated['id_kurikulum'] !== (int) $semesterKurikulum->id_kurikulum) {
                return ApiResponse::validationError([
                    'semester_kurikulum_id' => ['Semester kurikulum tidak sesuai dengan kurikulum yang dipilih.'],
                ], 'Validasi gagal');
            }

            $validated['id_kurikulum'] = $semesterKurikulum->id_kurikulum;
            $validated['semester'] = $semesterKurikulum->nomor_semester;
        } elseif (! empty($validated['semester'])) {
            $syncedSemester = SemesterKurikulum::firstOrCreate(
                [
                    'id_kurikulum' => (int) $validated['id_kurikulum'],
                    'nomor_semester' => (int) $validated['semester'],
                ],
                [
                    'nama_semester' => 'Semester '.(int) $validated['semester'],
                ]
            );
            $validated['semester_kurikulum_id'] = $syncedSemester->id;
        }

        $matkul->update($validated);
        $matkul->load(['kurikulum', 'semesterKurikulum']);

        return ApiResponse::success($matkul, 'Data Mata Kuliah berhasil diupdate');
    }

    public function destroy(string $id)
    {
        $matkul = MataKuliah::find($id);

        if (! $matkul) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        try {
            $matkul->delete();

            return ApiResponse::success(null, 'Data berhasil dihapus');
        } catch (QueryException $e) {
            // Error 23000 muncul saat dicoba dihapus tapi data masih nyangkut di tabel nilai / cpl
            if ($e->getCode() == '23000') {
                return ApiResponse::error('Matkul Masih Digunakan', 400);
            }

            return ApiResponse::error('Gagal menghapus data', 500);
        }
    }
}
