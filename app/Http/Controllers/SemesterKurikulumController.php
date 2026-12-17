<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Kurikulum;
use App\Models\MataKuliah;
use App\Models\SemesterKurikulum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SemesterKurikulumController extends Controller
{
    /**
     * Menampilkan daftar semester yang terdaftar di bawah kurikulum tertentu.
     */
    public function index(string $kurikulumId): JsonResponse
    {
        $kurikulum = Kurikulum::find($kurikulumId);

        if (! $kurikulum) {
            return ApiResponse::error('Data kurikulum tidak ditemukan', 404);
        }

        $semesters = SemesterKurikulum::query()
            ->where('id_kurikulum', $kurikulum->id)
            ->with(['mataKuliah' => fn ($q) => $q->orderBy('kode_mata_kuliah')])
            ->withCount('mataKuliah as jumlah_mata_kuliah')
            ->withSum('mataKuliah as total_sks', 'sks')
            ->orderBy('nomor_semester')
            ->get();

        return ApiResponse::success($semesters, 'Berhasil mengambil data Semester Kurikulum');
    }

    /**
     * Menambahkan satu semester atau meng-generate beberapa semester sekaligus di bawah kurikulum.
     */
    public function store(Request $request, string $kurikulumId): JsonResponse
    {
        $kurikulum = Kurikulum::find($kurikulumId);

        if (! $kurikulum) {
            return ApiResponse::error('Data kurikulum tidak ditemukan', 404);
        }

        if ($request->filled('jumlah_semester')) {
            $validated = $request->validate([
                'jumlah_semester' => ['required', 'integer', 'between:1,14'],
            ]);

            $created = DB::transaction(function () use ($kurikulum, $validated) {
                $semesters = [];
                for ($nomor = 1; $nomor <= (int) $validated['jumlah_semester']; $nomor++) {
                    $semesters[] = SemesterKurikulum::firstOrCreate(
                        [
                            'id_kurikulum' => $kurikulum->id,
                            'nomor_semester' => $nomor,
                        ],
                        [
                            'nama_semester' => "Semester {$nomor}",
                        ]
                    );
                }

                return $semesters;
            });

            return ApiResponse::success($created, 'Data Semester Kurikulum berhasil dibuat', 201);
        }

        $validated = $request->validate([
            'nomor_semester' => [
                'required',
                'integer',
                'between:1,14',
                Rule::unique('semester_kurikulum', 'nomor_semester')
                    ->where(fn ($q) => $q->where('id_kurikulum', $kurikulum->id)),
            ],
            'nama_semester' => ['nullable', 'string', 'max:100'],
        ], [
            'nomor_semester.unique' => 'Semester tersebut sudah terdaftar pada kurikulum ini',
        ]);

        $nomor = (int) $validated['nomor_semester'];
        $semester = SemesterKurikulum::create([
            'id_kurikulum' => $kurikulum->id,
            'nomor_semester' => $nomor,
            'nama_semester' => ! empty($validated['nama_semester'])
                ? trim((string) $validated['nama_semester'])
                : "Semester {$nomor}",
        ]);

        $semester->load('kurikulum');

        return ApiResponse::success($semester, 'Data Semester Kurikulum berhasil ditambahkan', 201);
    }

    /**
     * Menampilkan detail satu semester beserta daftar mata kuliahnya.
     */
    public function show(string $kurikulumId, string $semesterId): JsonResponse
    {
        $semester = SemesterKurikulum::query()
            ->where('id_kurikulum', $kurikulumId)
            ->with(['kurikulum', 'mataKuliah.cpl'])
            ->withCount('mataKuliah as jumlah_mata_kuliah')
            ->withSum('mataKuliah as total_sks', 'sks')
            ->find($semesterId);

        if (! $semester) {
            return ApiResponse::error('Data semester kurikulum tidak ditemukan', 404);
        }

        return ApiResponse::success($semester, 'Berhasil mengambil detail Semester Kurikulum');
    }

    /**
     * Memperbarui data semester kurikulum.
     */
    public function update(Request $request, string $kurikulumId, string $semesterId): JsonResponse
    {
        $semester = SemesterKurikulum::query()
            ->where('id_kurikulum', $kurikulumId)
            ->find($semesterId);

        if (! $semester) {
            return ApiResponse::error('Data semester kurikulum tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'nomor_semester' => [
                'sometimes',
                'required',
                'integer',
                'between:1,14',
                Rule::unique('semester_kurikulum', 'nomor_semester')
                    ->where(fn ($q) => $q->where('id_kurikulum', $kurikulumId))
                    ->ignore($semester->id),
            ],
            'nama_semester' => ['nullable', 'string', 'max:100'],
        ], [
            'nomor_semester.unique' => 'Semester tersebut sudah terdaftar pada kurikulum ini',
        ]);

        DB::transaction(function () use ($semester, $validated): void {
            $oldNomor = $semester->nomor_semester;
            $newNomor = isset($validated['nomor_semester'])
                ? (int) $validated['nomor_semester']
                : $oldNomor;

            $semester->update([
                'nomor_semester' => $newNomor,
                'nama_semester' => array_key_exists('nama_semester', $validated)
                    ? ($validated['nama_semester'] ?: "Semester {$newNomor}")
                    : $semester->nama_semester,
            ]);

            if ($newNomor !== $oldNomor) {
                MataKuliah::where('semester_kurikulum_id', $semester->id)
                    ->update(['semester' => $newNomor]);
            }
        });

        $semester->refresh()->load('kurikulum');

        return ApiResponse::success($semester, 'Data Semester Kurikulum berhasil diupdate');
    }

    /**
     * Menghapus semester kurikulum jika belum memiliki mata kuliah.
     */
    public function destroy(string $kurikulumId, string $semesterId): JsonResponse
    {
        $semester = SemesterKurikulum::query()
            ->where('id_kurikulum', $kurikulumId)
            ->find($semesterId);

        if (! $semester) {
            return ApiResponse::error('Data semester kurikulum tidak ditemukan', 404);
        }

        if ($semester->mataKuliah()->exists()) {
            return ApiResponse::error('Semester Kurikulum masih memiliki Mata Kuliah', 400);
        }

        $semester->delete();

        return ApiResponse::success(null, 'Data Semester Kurikulum berhasil dihapus');
    }

    /**
     * Menampilkan daftar mata kuliah di bawah semester kurikulum tertentu.
     */
    public function mataKuliah(string $kurikulumId, string $semesterId): JsonResponse
    {
        $semester = SemesterKurikulum::query()
            ->where('id_kurikulum', $kurikulumId)
            ->find($semesterId);

        if (! $semester) {
            return ApiResponse::error('Data semester kurikulum tidak ditemukan', 404);
        }

        $mataKuliah = MataKuliah::with(['kurikulum', 'semesterKurikulum', 'cpl'])
            ->where('id_kurikulum', $semester->id_kurikulum)
            ->where(function ($q) use ($semester) {
                $q->where('semester_kurikulum_id', $semester->id)
                    ->orWhere(function ($legacy) use ($semester) {
                        $legacy->whereNull('semester_kurikulum_id')
                            ->where('semester', $semester->nomor_semester);
                    });
            })
            ->orderBy('kode_mata_kuliah')
            ->get();

        return ApiResponse::success($mataKuliah, 'Berhasil mengambil data Mata Kuliah per Semester Kurikulum');
    }

    /**
     * Menambahkan mata kuliah langsung di bawah semester kurikulum tertentu.
     */
    public function storeMataKuliah(Request $request, string $kurikulumId, string $semesterId): JsonResponse
    {
        $semester = SemesterKurikulum::query()
            ->where('id_kurikulum', $kurikulumId)
            ->find($semesterId);

        if (! $semester) {
            return ApiResponse::error('Data semester kurikulum tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'kode_mata_kuliah' => [
                'required',
                'string',
                Rule::unique('mata_kuliah', 'kode_mata_kuliah')
                    ->where(fn ($q) => $q->where('id_kurikulum', $semester->id_kurikulum)),
            ],
            'nama_mata_kuliah' => ['required', 'string'],
            'sks' => ['required', 'integer', 'min:0'],
            'jenis' => ['nullable', 'in:Wajib,Pilihan'],
            'sks_teori' => ['nullable', 'integer', 'min:0'],
            'sks_praktik' => ['nullable', 'integer', 'min:0'],
        ], [
            'kode_mata_kuliah.unique' => 'Kode Mata Kuliah Sudah Ada',
        ]);

        $matkul = MataKuliah::create(array_merge($validated, [
            'id_kurikulum' => $semester->id_kurikulum,
            'semester_kurikulum_id' => $semester->id,
            'semester' => $semester->nomor_semester,
        ]));

        $matkul->load(['kurikulum', 'semesterKurikulum']);

        return ApiResponse::success($matkul, 'Data Mata Kuliah berhasil ditambahkan', 201);
    }
}
