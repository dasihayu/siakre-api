<?php

namespace App\Http\Controllers;

use App\Enums\JenisEvidencePrestasi;
use App\Helpers\ApiResponse;
use App\Models\EvidencePrestasiMahasiswa;
use App\Models\PrestasiMahasiswa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PrestasiMahasiswaController extends Controller
{
    /**
     * Tampil ringkasan prestasi mahasiswa berdasarkan tingkat dan tahun (Akreditasi).
     */
    public function summary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id_prodi' => ['nullable', 'integer', 'exists:prodi,id'],
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $prodiId = isset($validated['id_prodi']) ? (int) $validated['id_prodi'] : null;
        $tahun = isset($validated['tahun']) ? (int) $validated['tahun'] : null;
        $page = isset($validated['page']) ? (int) $validated['page'] : 1;
        $perPage = isset($validated['per_page']) ? (int) $validated['per_page'] : 25;

        $baseQuery = PrestasiMahasiswa::query()
            ->when($tahun !== null, fn (Builder $q) => $q->where('prestasi_mahasiswa.tahun', $tahun))
            ->when($prodiId !== null, function (Builder $q) use ($prodiId): void {
                $q->whereHas('mahasiswa', function (Builder $mhsQuery) use ($prodiId): void {
                    $mhsQuery->where(function (Builder $prodiScope) use ($prodiId): void {
                        $prodiScope->whereHas('enrollmentKelas', function (Builder $eq) use ($prodiId): void {
                            $eq->where('prodi_id', $prodiId)
                                ->orWhereHas('angkatanKelas', fn (Builder $akq) => $akq->where('prodi_id', $prodiId));
                        })->orWhereHas('nilaiMahasiswa.mataKuliahAngkatanKelas.angkatanKelas', function (Builder $nq) use ($prodiId): void {
                            $nq->where('prodi_id', $prodiId);
                        });
                    });
                });
            });

        $aggregates = (clone $baseQuery)
            ->leftJoin('jenis_prestasi', 'prestasi_mahasiswa.id_jenis_prestasi', '=', 'jenis_prestasi.id')
            ->selectRaw('prestasi_mahasiswa.tahun, jenis_prestasi.tingkat, COUNT(*) as jumlah')
            ->groupBy('prestasi_mahasiswa.tahun', 'jenis_prestasi.tingkat')
            ->get();

        $rincianTingkat = [
            'lokal' => 0,
            'regional' => 0,
            'nasional' => 0,
            'internasional' => 0,
        ];
        $perTahunMap = [];

        foreach ($aggregates as $row) {
            $rowTahun = (int) $row->tahun;
            $jumlah = (int) $row->jumlah;
            $tingkatKey = $row->tingkat !== null ? strtolower((string) $row->tingkat) : null;

            if (! isset($perTahunMap[$rowTahun])) {
                $perTahunMap[$rowTahun] = [
                    'tahun' => $rowTahun,
                    'total' => 0,
                    'lokal' => 0,
                    'regional' => 0,
                    'nasional' => 0,
                    'internasional' => 0,
                ];
            }

            $perTahunMap[$rowTahun]['total'] += $jumlah;

            if ($tingkatKey !== null && array_key_exists($tingkatKey, $rincianTingkat)) {
                $rincianTingkat[$tingkatKey] += $jumlah;
                $perTahunMap[$rowTahun][$tingkatKey] += $jumlah;
            }
        }

        krsort($perTahunMap);

        $paginator = (clone $baseQuery)
            ->with([
                'mahasiswa:id,nim,nama_mahasiswa',
                'jenisPrestasi:id,kode,nama,kategori,tingkat',
                'evidence:id,id_prestasi_mahasiswa,jenis_evidence,judul,url',
            ])
            ->orderByDesc('tahun')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $daftarPrestasi = $paginator->getCollection()->map(function (PrestasiMahasiswa $item): array {
            return [
                'id' => (int) $item->id,
                'id_mahasiswa' => (int) $item->id_mahasiswa,
                'nim' => $item->mahasiswa?->nim !== null ? (int) $item->mahasiswa->nim : null,
                'nim_display' => $item->mahasiswa?->nim_display,
                'nama_mahasiswa' => $item->mahasiswa?->nama_mahasiswa,
                'id_jenis_prestasi' => $item->id_jenis_prestasi !== null ? (int) $item->id_jenis_prestasi : null,
                'kategori' => $item->jenisPrestasi?->kategori,
                'tingkat' => $item->jenisPrestasi?->tingkat,
                'nama_aktivitas' => $item->nama_aktivitas,
                'tahun' => (int) $item->tahun,
                'created_at' => $item->created_at?->toISOString(),
                'updated_at' => $item->updated_at?->toISOString(),
                'evidence' => $item->evidence->map(function (EvidencePrestasiMahasiswa $ev): array {
                    return [
                        'id' => (int) $ev->id,
                        'jenis_evidence' => $ev->jenis_evidence instanceof JenisEvidencePrestasi
                            ? $ev->jenis_evidence->value
                            : $ev->jenis_evidence,
                        'judul' => $ev->judul,
                        'url' => $ev->url,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        return ApiResponse::successWithMeta(
            data: [
                'filter' => [
                    'id_prodi' => $prodiId,
                    'tahun' => $tahun,
                ],
                'total_prestasi' => $paginator->total(),
                'rincian_tingkat' => $rincianTingkat,
                'rekap_per_tahun' => array_values($perTahunMap),
                'daftar_prestasi' => $daftarPrestasi,
            ],
            meta: [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'source' => 'siakre-api-akademik',
            ],
            message: 'Berhasil mengambil ringkasan prestasi mahasiswa',
        );
    }

    /**
     * Tampil semua data prestasi mahasiswa beserta relasi mahasiswa dan evidence.
     */
    public function index(Request $request): JsonResponse
    {
        $query = PrestasiMahasiswa::with(['mahasiswa', 'evidence', 'jenisPrestasi'])
            ->orderByDesc('tahun')
            ->orderByDesc('id');

        if ($request->filled('id_mahasiswa')) {
            $query->where('id_mahasiswa', (int) $request->query('id_mahasiswa'));
        }

        if ($request->filled('tahun')) {
            $query->where('tahun', (int) $request->query('tahun'));
        }

        if ($request->filled('id_jenis_prestasi')) {
            $query->where('id_jenis_prestasi', (int) $request->query('id_jenis_prestasi'));
        }

        $data = $query->get();

        return ApiResponse::success($data, 'Berhasil mengambil data Prestasi Mahasiswa');
    }

    /**
     * Tambah data prestasi mahasiswa baru beserta batch evidence jika ada.
     */
    public function store(Request $request): JsonResponse
    {
        $this->normalizeEvidencePayload($request);

        $validated = $request->validate([
            'id_mahasiswa' => 'required|exists:data_mahasiswa,id',
            'id_jenis_prestasi' => 'nullable|exists:jenis_prestasi,id',
            'nama_aktivitas' => 'required|string|max:255',
            'tahun' => 'required|integer',
            'evidence' => 'nullable|array',
            'evidence.*.id' => 'nullable|integer',
            'evidence.*.url' => 'required|url|max:2048',
            'evidence.*.jenis_evidence' => ['nullable', 'string', Rule::in(JenisEvidencePrestasi::values())],
            'evidence.*.judul' => 'nullable|string|max:255',
        ], [
            'id_mahasiswa.required' => 'Mahasiswa wajib dipilih.',
            'id_mahasiswa.exists' => 'Data mahasiswa tidak valid.',
            'id_jenis_prestasi.exists' => 'Data jenis prestasi tidak valid.',
            'nama_aktivitas.required' => 'Nama aktivitas atau prestasi wajib diisi.',
            'tahun.required' => 'Tahun perolehan prestasi wajib diisi.',
            'evidence.*.url.required' => 'URL berkas bukti prestasi wajib diisi.',
            'evidence.*.url.url' => 'Format URL berkas bukti prestasi tidak valid.',
            'evidence.*.url.max' => 'URL berkas bukti prestasi maksimal 2048 karakter.',
            'evidence.*.jenis_evidence.in' => 'Jenis evidence prestasi tidak valid.',
        ]);

        $prestasi = DB::transaction(function () use ($validated) {
            $prestasi = PrestasiMahasiswa::create([
                'id_mahasiswa' => $validated['id_mahasiswa'],
                'id_jenis_prestasi' => $validated['id_jenis_prestasi'] ?? null,
                'nama_aktivitas' => $validated['nama_aktivitas'],
                'tahun' => $validated['tahun'],
            ]);

            if (! empty($validated['evidence'])) {
                foreach ($validated['evidence'] as $item) {
                    $prestasi->evidence()->create([
                        'url' => $item['url'],
                        'jenis_evidence' => $item['jenis_evidence'] ?? JenisEvidencePrestasi::SERTIFIKAT->value,
                        'judul' => $item['judul'] ?? null,
                    ]);
                }
            }

            return $prestasi;
        });

        $prestasi->load(['mahasiswa', 'evidence', 'jenisPrestasi']);

        return ApiResponse::success($prestasi, 'Data Prestasi Mahasiswa berhasil ditambahkan', 201);
    }

    /**
     * Tampil satu data spesifik prestasi mahasiswa.
     */
    public function show(string $id): JsonResponse
    {
        $prestasi = PrestasiMahasiswa::with(['mahasiswa', 'evidence', 'jenisPrestasi'])->find($id);

        if (! $prestasi) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        return ApiResponse::success($prestasi, 'Berhasil mengambil detail data Prestasi Mahasiswa');
    }

    /**
     * Update data prestasi mahasiswa beserta batch evidence.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $prestasi = PrestasiMahasiswa::find($id);

        if (! $prestasi) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $this->normalizeEvidencePayload($request);

        $validated = $request->validate([
            'id_mahasiswa' => 'required|exists:data_mahasiswa,id',
            'id_jenis_prestasi' => 'nullable|exists:jenis_prestasi,id',
            'nama_aktivitas' => 'required|string|max:255',
            'tahun' => 'required|integer',
            'evidence' => 'nullable|array',
            'evidence.*.id' => 'nullable|integer',
            'evidence.*.url' => 'required|url|max:2048',
            'evidence.*.jenis_evidence' => ['nullable', 'string', Rule::in(JenisEvidencePrestasi::values())],
            'evidence.*.judul' => 'nullable|string|max:255',
        ], [
            'id_mahasiswa.required' => 'Mahasiswa wajib dipilih.',
            'id_mahasiswa.exists' => 'Data mahasiswa tidak valid.',
            'id_jenis_prestasi.exists' => 'Data jenis prestasi tidak valid.',
            'nama_aktivitas.required' => 'Nama aktivitas atau prestasi wajib diisi.',
            'tahun.required' => 'Tahun perolehan prestasi wajib diisi.',
            'evidence.*.url.required' => 'URL berkas bukti prestasi wajib diisi.',
            'evidence.*.url.url' => 'Format URL berkas bukti prestasi tidak valid.',
            'evidence.*.url.max' => 'URL berkas bukti prestasi maksimal 2048 karakter.',
            'evidence.*.jenis_evidence.in' => 'Jenis evidence prestasi tidak valid.',
        ]);

        $prestasi = DB::transaction(function () use ($prestasi, $validated, $request) {
            $prestasi->update([
                'id_mahasiswa' => $validated['id_mahasiswa'],
                'id_jenis_prestasi' => array_key_exists('id_jenis_prestasi', $validated) ? $validated['id_jenis_prestasi'] : $prestasi->id_jenis_prestasi,
                'nama_aktivitas' => $validated['nama_aktivitas'],
                'tahun' => $validated['tahun'],
            ]);

            if ($request->has('evidence')) {
                $evidenceData = $validated['evidence'] ?? [];
                $keptIds = [];

                foreach ($evidenceData as $item) {
                    if (! empty($item['id'])) {
                        $existing = $prestasi->evidence()->where('id', $item['id'])->first();
                        if ($existing) {
                            $existing->update([
                                'url' => $item['url'],
                                'jenis_evidence' => $item['jenis_evidence'] ?? JenisEvidencePrestasi::SERTIFIKAT->value,
                                'judul' => $item['judul'] ?? null,
                            ]);
                            $keptIds[] = $existing->id;

                            continue;
                        }
                    }

                    $created = $prestasi->evidence()->create([
                        'url' => $item['url'],
                        'jenis_evidence' => $item['jenis_evidence'] ?? JenisEvidencePrestasi::SERTIFIKAT->value,
                        'judul' => $item['judul'] ?? null,
                    ]);
                    $keptIds[] = $created->id;
                }

                $prestasi->evidence()->whereNotIn('id', $keptIds)->delete();
            }

            return $prestasi;
        });

        $prestasi->load(['mahasiswa', 'evidence', 'jenisPrestasi']);

        return ApiResponse::success($prestasi, 'Data Prestasi Mahasiswa berhasil diupdate');
    }

    /**
     * Hapus data prestasi mahasiswa dan berkas buktinya.
     */
    public function destroy(string $id): JsonResponse
    {
        $prestasi = PrestasiMahasiswa::find($id);

        if (! $prestasi) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        try {
            DB::transaction(function () use ($prestasi) {
                $prestasi->evidence()->delete();
                $prestasi->delete();
            });

            return ApiResponse::success(null, 'Data berhasil dihapus');
        } catch (QueryException $e) {
            return ApiResponse::error('Gagal menghapus data karena masih terikat relasi', 400);
        }
    }

    /**
     * Normalisasi payload batch evidence agar mendukung format string url maupun objek.
     */
    protected function normalizeEvidencePayload(Request $request): void
    {
        if (! $request->has('evidence') || is_null($request->input('evidence'))) {
            return;
        }

        $rawEvidence = $request->input('evidence');
        if (! is_array($rawEvidence)) {
            $rawEvidence = [$rawEvidence];
        }

        $normalized = array_map(function ($item) {
            if (is_string($item)) {
                return [
                    'url' => trim($item),
                    'jenis_evidence' => JenisEvidencePrestasi::SERTIFIKAT->value,
                    'judul' => null,
                ];
            }

            if (is_array($item)) {
                return [
                    'id' => $item['id'] ?? null,
                    'url' => isset($item['url']) ? trim((string) $item['url']) : (isset($item['evidence']) ? trim((string) $item['evidence']) : null),
                    'jenis_evidence' => $item['jenis_evidence'] ?? JenisEvidencePrestasi::SERTIFIKAT->value,
                    'judul' => $item['judul'] ?? null,
                ];
            }

            return $item;
        }, $rawEvidence);

        $request->merge(['evidence' => $normalized]);
    }
}
