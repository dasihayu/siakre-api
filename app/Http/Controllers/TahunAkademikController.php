<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\AngkatanKelas;
use App\Models\Prodi;
use App\Models\TahunAkademik;
use App\Services\KenaikanTingkatService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TahunAkademikController extends Controller
{
    public function __construct(
        protected KenaikanTingkatService $kenaikanTingkatService,
    ) {}

    public function index(Request $request)
    {
        try {
            $query = TahunAkademik::query()
                ->withCount('angkatanKelas as jumlah_kelas')
                ->with(['angkatanKelas.prodi']);

            if ($request->has('semester')) {
                $query->where('semester', $request->query('semester'));
            }

            if ($request->has('tahun')) {
                $query->where('tahun', $request->query('tahun'));
            }

            if ($request->has('is_active')) {
                $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
            }

            $defaultProdi = Prodi::first();
            // Ambil tahun akademik yang aktif untuk acuan label TS
            $activeTa = TahunAkademik::where('is_active', true)->first();

            if ($request->has('per_page')) {
                /** @var LengthAwarePaginator $paginator */
                $paginator = $query->paginate($request->get('per_page', 10));
                $paginator->getCollection()->transform(fn (TahunAkademik $ta) => $this->formatTahunAkademik($ta, $defaultProdi, $activeTa));

                return ApiResponse::success($paginator, 'Berhasil mendapatkan data tahun akademik');
            }

            $tahunAkademik = $query->get()->map(fn (TahunAkademik $ta) => $this->formatTahunAkademik($ta, $defaultProdi, $activeTa));

            return ApiResponse::success($tahunAkademik, 'Berhasil mendapatkan data tahun akademik');
        } catch (\Exception $e) {
            return ApiResponse::error('Gagal memuat data tahun akademik: '.$e->getMessage(), 500);
        }
    }

    protected function formatTahunAkademik(TahunAkademik $ta, ?Prodi $defaultProdi = null, ?TahunAkademik $activeTa = null): array
    {
        $prodiModel = $ta->relationLoaded('angkatanKelas')
            ? $ta->angkatanKelas->first()?->prodi
            : null;
        $prodiModel = $prodiModel ?? $defaultProdi;

        // Logika Generator Label TS (TS, TS-1, TS-2, dst.) relatif terhadap is_active = true
        $labelTs = 'TS';
        if ($activeTa) {
            $activeStart = intval(substr($activeTa->tahun, 0, 4));
            $currentStart = intval(substr($ta->tahun, 0, 4));
            $diff = $activeStart - $currentStart;

            if ($diff > 0) {
                $labelTs = 'TS-'.$diff;
            } elseif ($diff < 0) {
                $labelTs = 'TS+'.abs($diff);
            }
        }

        return [
            'id' => $ta->id,
            'tahun' => $ta->tahun,
            'semester' => $ta->semester,
            'nama_tahun_akademik' => $ta->nama_tahun_akademik,
            'is_active' => (bool) $ta->is_active,
            'label_ts' => $labelTs, // Ditambahkan sesuai instruksi lembar tugas M4
            'jumlah_kelas' => (int) ($ta->jumlah_kelas ?? $ta->angkatanKelas()->count()),
            'prodi' => $prodiModel ? [
                'id' => $prodiModel->id,
                'kode_prodi' => $prodiModel->kode_prodi,
                'nama_prodi' => $prodiModel->nama_prodi,
                'nama' => $prodiModel->nama_prodi,
            ] : null,
            'created_at' => $ta->created_at,
            'updated_at' => $ta->updated_at,
        ];
    }

    public function store(Request $request)
    {
        try {
            $semester = $request->input('semester');

            $validated = $request->validate([
                'tahun' => [
                    'required',
                    'string',
                    'max:20',
                    Rule::unique('tahun_akademik', 'tahun')->where(function ($query) use ($semester) {
                        return $query->where('semester', $semester);
                    }),
                ],
                'semester' => 'required|in:Ganjil,Genap,Pendek',
                'is_active' => 'boolean',
                'auto_naik_tingkat' => 'sometimes|boolean',
                'source_tahun_akademik_id' => 'nullable|integer|exists:tahun_akademik,id',
                'enroll_mata_kuliah' => 'sometimes|boolean',
                'auto_lulus' => 'sometimes|boolean',
                'tanggal_kelulusan' => 'nullable|date',
            ]);

            DB::beginTransaction();

            // Enforce validasi agar hanya ada tepat satu tahun akademik berstatus aktif
            if (isset($validated['is_active']) && $validated['is_active']) {
                TahunAkademik::where('is_active', true)->update(['is_active' => false]);
            }

            $tahunAkademik = TahunAkademik::create([
                'tahun' => $validated['tahun'],
                'semester' => $validated['semester'],
                'is_active' => $validated['is_active'] ?? false,
            ]);

            DB::commit();

            if (! empty($validated['auto_naik_tingkat'])) {
                $sourceTa = ! empty($validated['source_tahun_akademik_id'])
                    ? TahunAkademik::find($validated['source_tahun_akademik_id'])
                    : null;

                $promotionSummary = $this->kenaikanTingkatService->promote($tahunAkademik, $sourceTa, [
                    'enroll_mata_kuliah' => $validated['enroll_mata_kuliah'] ?? true,
                    'auto_lulus' => $validated['auto_lulus'] ?? true,
                    'tanggal_kelulusan' => $validated['tanggal_kelulusan'] ?? null,
                ]);

                $tahunAkademik->setAttribute('kenaikan_tingkat', $promotionSummary);
            }

            return ApiResponse::success($tahunAkademik, 'Tahun akademik berhasil ditambahkan', 201);
        } catch (ValidationException $e) {
            DB::rollBack();

            return ApiResponse::validationError($e->errors(), 'Validasi gagal');
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return ApiResponse::error('Gagal menambahkan tahun akademik: '.$e->getMessage(), 500);
        }
    }

    public function show($id)
    {
        $tahunAkademik = TahunAkademik::withCount('angkatanKelas as jumlah_kelas')
            ->with(['angkatanKelas.prodi'])
            ->find($id);

        if (! $tahunAkademik) {
            return ApiResponse::error('Data tahun akademik tidak ditemukan', 404);
        }

        $activeTa = TahunAkademik::where('is_active', true)->first();

        return ApiResponse::success(
            $this->formatTahunAkademik($tahunAkademik, Prodi::first(), $activeTa),
            'Detail tahun akademik berhasil ditemukan'
        );
    }

    public function kelas(Request $request, $id)
    {
        $tahunAkademik = TahunAkademik::find($id);

        if (! $tahunAkademik) {
            return ApiResponse::error('Data tahun akademik tidak ditemukan', 404);
        }

        $query = AngkatanKelas::with(['kelas', 'angkatan', 'prodi', 'tahunAkademik'])
            ->withCount([
                'enrollmentKelas as jumlah_mahasiswa',
                'mataKuliahAngkatanKelas as jumlah_mata_kuliah',
            ])
            ->where('tahun_akademik_id', $id)
            ->orderBy('kelas_id');

        $transform = function (AngkatanKelas $ak) {
            return [
                'id' => $ak->kelas_id,
                'angkatan_kelas_id' => $ak->id,
                'kelas' => $ak->kelas?->kelas,
                'nama' => $ak->kelas?->kelas,
                'nama_kelas' => $ak->kelas?->kelas,
                'angkatan_id' => $ak->angkatan_id,
                'angkatan' => $ak->angkatan,
                'prodi_id' => $ak->prodi_id,
                'prodi' => $ak->prodi ? [
                    'id' => $ak->prodi->id,
                    'kode_prodi' => $ak->prodi->kode_prodi,
                    'nama_prodi' => $ak->prodi->nama_prodi,
                    'nama' => $ak->prodi->nama_prodi,
                ] : null,
                'tahun_akademik_id' => $ak->tahun_akademik_id,
                'tahun_akademik' => $ak->tahunAkademik,
                'jumlah_mahasiswa' => (int) ($ak->jumlah_mahasiswa ?? 0),
                'jumlah_mata_kuliah' => (int) ($ak->jumlah_mata_kuliah ?? 0),
            ];
        };

        if ($request->has('per_page')) {
            /** @var LengthAwarePaginator $paginator */
            $paginator = $query->paginate($request->get('per_page', 10));
            $paginator->getCollection()->transform($transform);

            return ApiResponse::success($paginator, 'Berhasil mendapatkan daftar kelas pada tahun akademik');
        }

        return ApiResponse::success(
            $query->get()->map($transform),
            'Berhasil mendapatkan daftar kelas pada tahun akademik'
        );
    }

    public function update(Request $request, $id)
    {
        $tahunAkademik = TahunAkademik::find($id);

        if (! $tahunAkademik) {
            return ApiResponse::error('Data tahun akademik tidak ditemukan', 404);
        }

        try {
            $semester = $request->input('semester', $tahunAkademik->semester);

            $validated = $request->validate([
                'tahun' => [
                    'required',
                    'string',
                    'max:20',
                    Rule::unique('tahun_akademik', 'tahun')->where(function ($query) use ($semester) {
                        return $query->where('semester', $semester);
                    })->ignore($id),
                ],
                'semester' => 'required|in:Ganjil,Genap,Pendek',
                'is_active' => 'boolean',
                'auto_naik_tingkat' => 'sometimes|boolean',
                'source_tahun_akademik_id' => 'nullable|integer|exists:tahun_akademik,id',
                'enroll_mata_kuliah' => 'sometimes|boolean',
                'auto_lulus' => 'sometimes|boolean',
                'tanggal_kelulusan' => 'nullable|date',
            ]);

            DB::beginTransaction();

            // Enforce validasi single active saat update
            if (isset($validated['is_active']) && $validated['is_active']) {
                TahunAkademik::where('id', '!=', $id)->update(['is_active' => false]);
            }

            $tahunAkademik->update([
                'tahun' => $validated['tahun'],
                'semester' => $validated['semester'],
                'is_active' => $validated['is_active'] ?? $tahunAkademik->is_active,
            ]);

            DB::commit();

            if (! empty($validated['auto_naik_tingkat'])) {
                $sourceTa = ! empty($validated['source_tahun_akademik_id'])
                    ? TahunAkademik::find($validated['source_tahun_akademik_id'])
                    : null;

                $promotionSummary = $this->kenaikanTingkatService->promote($tahunAkademik, $sourceTa, [
                    'enroll_mata_kuliah' => $validated['enroll_mata_kuliah'] ?? true,
                    'auto_lulus' => $validated['auto_lulus'] ?? true,
                    'tanggal_kelulusan' => $validated['tanggal_kelulusan'] ?? null,
                ]);

                $tahunAkademik->setAttribute('kenaikan_tingkat', $promotionSummary);
            }

            return ApiResponse::success($tahunAkademik, 'Tahun akademik berhasil diperbarui');
        } catch (ValidationException $e) {
            DB::rollBack();

            return ApiResponse::validationError($e->errors(), 'Validasi gagal');
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return ApiResponse::error('Gagal memperbarui tahun akademik: '.$e->getMessage(), 500);
        }
    }

    /**
     * Simulasi (dry-run) kenaikan semester / tingkat otomatis ke Tahun Akademik target.
     */
    public function previewNaikTingkat(Request $request, string $id)
    {
        $targetTa = TahunAkademik::find($id);

        if (! $targetTa) {
            return ApiResponse::error('Data tahun akademik target tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'source_tahun_akademik_id' => ['nullable', 'integer', 'exists:tahun_akademik,id'],
            'prodi_id' => ['nullable', 'integer', 'exists:prodi,id'],
            'angkatan_ids' => ['nullable', 'array'],
            'angkatan_ids.*' => ['integer', 'exists:angkatan,id'],
            'enroll_mata_kuliah' => ['sometimes', 'boolean'],
            'auto_lulus' => ['sometimes', 'boolean'],
            'tanggal_kelulusan' => ['nullable', 'date'],
            'max_semester' => ['nullable', 'integer', 'between:1,14'],
        ]);

        try {
            $sourceTa = ! empty($validated['source_tahun_akademik_id'])
                ? TahunAkademik::find($validated['source_tahun_akademik_id'])
                : null;

            $summary = $this->kenaikanTingkatService->promote($targetTa, $sourceTa, [
                'dry_run' => true,
                'prodi_id' => $validated['prodi_id'] ?? null,
                'angkatan_ids' => $validated['angkatan_ids'] ?? null,
                'enroll_mata_kuliah' => $validated['enroll_mata_kuliah'] ?? true,
                'auto_lulus' => $validated['auto_lulus'] ?? true,
                'tanggal_kelulusan' => $validated['tanggal_kelulusan'] ?? null,
                'max_semester' => $validated['max_semester'] ?? null,
            ]);

            return ApiResponse::success($summary, 'Simulasi kenaikan tingkat berhasil dihitung');
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    /**
     * Menjalankan kenaikan semester / tingkat otomatis ke Tahun Akademik target.
     */
    public function naikTingkat(Request $request, string $id)
    {
        $targetTa = TahunAkademik::find($id);

        if (! $targetTa) {
            return ApiResponse::error('Data tahun akademik target tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'source_tahun_akademik_id' => ['nullable', 'integer', 'exists:tahun_akademik,id'],
            'prodi_id' => ['nullable', 'integer', 'exists:prodi,id'],
            'angkatan_ids' => ['nullable', 'array'],
            'angkatan_ids.*' => ['integer', 'exists:angkatan,id'],
            'enroll_mata_kuliah' => ['sometimes', 'boolean'],
            'activate_target' => ['sometimes', 'boolean'],
            'auto_lulus' => ['sometimes', 'boolean'],
            'tanggal_kelulusan' => ['nullable', 'date'],
            'dry_run' => ['sometimes', 'boolean'],
            'max_semester' => ['nullable', 'integer', 'between:1,14'],
        ]);

        try {
            $sourceTa = ! empty($validated['source_tahun_akademik_id'])
                ? TahunAkademik::find($validated['source_tahun_akademik_id'])
                : null;

            $summary = $this->kenaikanTingkatService->promote($targetTa, $sourceTa, [
                'dry_run' => (bool) ($validated['dry_run'] ?? false),
                'prodi_id' => $validated['prodi_id'] ?? null,
                'angkatan_ids' => $validated['angkatan_ids'] ?? null,
                'enroll_mata_kuliah' => $validated['enroll_mata_kuliah'] ?? true,
                'activate_target' => (bool) ($validated['activate_target'] ?? false),
                'auto_lulus' => $validated['auto_lulus'] ?? true,
                'tanggal_kelulusan' => $validated['tanggal_kelulusan'] ?? null,
                'max_semester' => $validated['max_semester'] ?? null,
            ]);

            $message = $summary['dry_run']
                ? 'Simulasi kenaikan tingkat berhasil dihitung'
                : 'Proses kenaikan tingkat otomatis berhasil dijalankan';

            return ApiResponse::success($summary, $message);
        } catch (InvalidArgumentException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }

    public function destroy($id)
    {
        $tahunAkademik = TahunAkademik::find($id);

        if (! $tahunAkademik) {
            return ApiResponse::error('Data tahun akademik tidak ditemukan', 404);
        }

        try {
            $tahunAkademik->delete();

            return ApiResponse::success(null, 'Tahun akademik berhasil dihapus');
        } catch (\Exception $e) {
            return ApiResponse::error('Gagal menghapus tahun akademik: '.$e->getMessage(), 500);
        }
    }
}
