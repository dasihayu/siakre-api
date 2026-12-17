<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Angkatan;
use App\Models\AngkatanKelas;
use App\Models\EnrollmentKelas;
use App\Models\EnrollmentMataKuliah;
use App\Models\Mahasiswa;
use App\Models\MataKuliah;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use App\Models\StatusMahasiswa;
use App\Models\TahunAkademik;
use App\Services\KenaikanTingkatService;
use App\Services\SpreadsheetService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AngkatanKelasController extends Controller
{
    public function index(Request $request)
    {
        $query = AngkatanKelas::with([
            'kelas',
            'angkatan.kurikulum',
            'prodi',
            'tahunAkademik',
            'kurikulum',
        ])
            ->withCount([
                'enrollmentKelas as jumlah_mahasiswa',
                'mataKuliahAngkatanKelas as jumlah_mata_kuliah',
            ]);

        if ($request->filled('tahun_akademik_id')) {
            $query->where('tahun_akademik_id', $request->query('tahun_akademik_id'));
        }

        if ($request->filled('kelas_id')) {
            $query->where('kelas_id', $request->query('kelas_id'));
        }

        if ($request->filled('angkatan_id')) {
            $query->where('angkatan_id', $request->query('angkatan_id'));
        }

        if ($request->filled('prodi_id')) {
            $query->where('prodi_id', $request->query('prodi_id'));
        }

        if ($request->filled('id_kurikulum')) {
            $kurikulumId = (int) $request->query('id_kurikulum');
            $query->where(function ($q) use ($kurikulumId) {
                $q->where('id_kurikulum', $kurikulumId)
                    ->orWhere(function ($fallback) use ($kurikulumId) {
                        $fallback->whereNull('id_kurikulum')
                            ->whereHas('angkatan', fn ($aq) => $aq->where('id_kurikulum', $kurikulumId));
                    });
            });
        }

        $collection = $query->get();

        if ($request->boolean('latest_only')) {
            $collection = $this->filterLatestPerAngkatan($collection);
        }

        $data = $collection->map(fn (AngkatanKelas $ak) => $this->appendSemesterMeta($ak))->values();

        return ApiResponse::success($data, 'Berhasil mengambil data Angkatan Kelas');
    }

    /**
     * Saring angkatan_kelas agar per angkatan hanya menampilkan kelas pada Tahun Akademik aktif
     * (atau Tahun Akademik terakhir yang pernah dimiliki angkatan tersebut jika sudah lulus/tidak ada di TA aktif).
     *
     * @param  Collection<int, AngkatanKelas>  $items
     * @return Collection<int, AngkatanKelas>
     */
    protected function filterLatestPerAngkatan(Collection $items): Collection
    {
        if ($items->isEmpty()) {
            return $items;
        }

        $activeTaId = TahunAkademik::where('is_active', true)->value('id');

        return $items
            ->groupBy('angkatan_id')
            ->flatMap(function (Collection $group) use ($activeTaId): Collection {
                if ($activeTaId !== null) {
                    $activeRows = $group->where('tahun_akademik_id', $activeTaId);
                    if ($activeRows->isNotEmpty()) {
                        return $activeRows->values();
                    }
                }

                $latestTaId = $group
                    ->sortByDesc(function (AngkatanKelas $ak): array {
                        $ta = $ak->tahunAkademik;
                        $startYear = 0;
                        if ($ta && preg_match('/^(\d{4})/', (string) $ta->tahun, $m)) {
                            $startYear = (int) $m[1];
                        }
                        $semRank = $ta && strtolower((string) $ta->semester) === 'genap' ? 2 : 1;

                        return [$startYear, $semRank, (int) $ak->tahun_akademik_id];
                    })
                    ->first()
                    ?->tahun_akademik_id;

                return $group->where('tahun_akademik_id', $latestTaId)->values();
            })
            ->values();
    }

    public function store(Request $request)
    {
        if (! $request->has('id_kurikulum') && $request->has('kurikulum_id')) {
            $request->merge(['id_kurikulum' => $request->input('kurikulum_id')]);
        }

        $validated = $request->validate([
            'kelas_id' => 'required|exists:kelas,id',
            'angkatan_id' => 'required|exists:angkatan,id',
            'prodi_id' => 'required|exists:prodi,id',
            'tahun_akademik_id' => 'required|exists:tahun_akademik,id',
            'id_kurikulum' => 'nullable|integer|exists:kurikulum,id',
        ]);

        $duplicate = AngkatanKelas::where('kelas_id', $validated['kelas_id'])
            ->where('angkatan_id', $validated['angkatan_id'])
            ->where('prodi_id', $validated['prodi_id'])
            ->where('tahun_akademik_id', $validated['tahun_akademik_id'])
            ->exists();

        if ($duplicate) {
            return ApiResponse::validationError([
                'kelas_id' => ['Kombinasi kelas, angkatan, prodi, dan tahun akademik sudah terdaftar.'],
            ], 'Data Angkatan Kelas sudah ada');
        }

        if (! array_key_exists('id_kurikulum', $validated) || $validated['id_kurikulum'] === null) {
            $angkatan = Angkatan::find($validated['angkatan_id']);
            $validated['id_kurikulum'] = $angkatan?->id_kurikulum;
        }

        $enrolledCourseCount = 0;

        $angkatanKelas = DB::transaction(function () use ($validated, &$enrolledCourseCount): AngkatanKelas {
            $created = AngkatanKelas::create($validated);
            $enrolledCourseCount = KenaikanTingkatService::syncKurikulumMataKuliahForClass($created);

            return $created;
        });

        $angkatanKelas->load(['kelas', 'angkatan.kurikulum', 'prodi', 'tahunAkademik', 'kurikulum'])
            ->loadCount([
                'enrollmentKelas as jumlah_mahasiswa',
                'mataKuliahAngkatanKelas as jumlah_mata_kuliah',
            ]);
        $angkatanKelas->setAttribute('mata_kuliah_ditambahkan', $enrolledCourseCount);

        return ApiResponse::success(
            $this->appendSemesterMeta($angkatanKelas),
            'Data Angkatan Kelas berhasil ditambahkan',
            201
        );
    }

    public function show(string $id)
    {
        $angkatanKelas = AngkatanKelas::with([
            'kelas',
            'angkatan.kurikulum',
            'prodi',
            'tahunAkademik',
            'kurikulum',
        ])->find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        return ApiResponse::success(
            $this->appendSemesterMeta($angkatanKelas),
            'Berhasil mengambil detail data Angkatan Kelas'
        );
    }

    public function update(Request $request, string $id)
    {
        $angkatanKelas = AngkatanKelas::find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        if (! $request->has('id_kurikulum') && $request->has('kurikulum_id')) {
            $request->merge(['id_kurikulum' => $request->input('kurikulum_id')]);
        }

        $validated = $request->validate([
            'kelas_id' => 'required|exists:kelas,id',
            'angkatan_id' => 'required|exists:angkatan,id',
            'prodi_id' => 'required|exists:prodi,id',
            'tahun_akademik_id' => 'required|exists:tahun_akademik,id',
            'id_kurikulum' => 'sometimes|nullable|integer|exists:kurikulum,id',
        ]);

        $angkatanKelas->update($validated);
        $angkatanKelas->load(['kelas', 'angkatan.kurikulum', 'prodi', 'tahunAkademik', 'kurikulum']);

        return ApiResponse::success(
            $this->appendSemesterMeta($angkatanKelas),
            'Data Angkatan Kelas berhasil diupdate'
        );
    }

    public function destroy(string $id)
    {
        $angkatanKelas = AngkatanKelas::find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        DB::transaction(function () use ($angkatanKelas): void {
            $enrollmentIds = EnrollmentKelas::where('angkatan_kelas_id', $angkatanKelas->id)->pluck('id');
            $statusIds = $enrollmentIds->isNotEmpty()
                ? StatusMahasiswa::whereIn('id_enrollment_mahasiswa_angkatan_kelas', $enrollmentIds)->pluck('id')
                : collect();
            $mkAkIds = MataKuliahAngkatanKelas::where('angkatan_kelas_id', $angkatanKelas->id)->pluck('id');

            if ($mkAkIds->isNotEmpty()) {
                NilaiMahasiswa::whereIn('mata_kuliah_angkatan_kelas_id', $mkAkIds)->delete();
                MataKuliahAngkatanKelas::whereIn('id', $mkAkIds)->delete();
            }

            if ($statusIds->isNotEmpty()) {
                DB::table('data_mahasiswa')
                    ->whereIn('id_status_terkini', $statusIds)
                    ->update(['id_status_terkini' => null]);

                DB::table('riwayat_status_mahasiswa')
                    ->whereIn('id_status', $statusIds)
                    ->delete();

                StatusMahasiswa::whereIn('id', $statusIds)->delete();
            }

            if ($enrollmentIds->isNotEmpty()) {
                EnrollmentKelas::whereIn('id', $enrollmentIds)->delete();
            }

            $angkatanKelas->delete();
        });

        return ApiResponse::success(null, 'Data berhasil dihapus');
    }

    public function mahasiswa(string $id)
    {
        $angkatanKelas = AngkatanKelas::find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data Angkatan Kelas tidak ditemukan', 404);
        }

        $enrollments = EnrollmentKelas::with(['mahasiswa', 'prodi'])
            ->where('angkatan_kelas_id', $id)
            ->get();

        $data = $enrollments->map(function ($enrollment) {
            $mhs = $enrollment->mahasiswa;

            return [
                'id' => $mhs?->id,
                'nim' => $mhs?->nim,
                'nama_mahasiswa' => $mhs?->nama_mahasiswa,
                'tahun_masuk' => $mhs?->tahun_masuk,
                'jenis_pendaftaran' => $mhs?->jenis_pendaftaran,
                'tanggal_kelulusan' => $mhs?->tanggal_kelulusan,
                'masa_studi_bulan' => $mhs?->masa_studi_bulan,
                'enrollment_id' => $enrollment->id,
                'enrollment_mahasiswa_angkatan_kelas_id' => $enrollment->id,
                'angkatan_kelas_id' => $enrollment->angkatan_kelas_id,
                'prodi_id' => $enrollment->prodi_id,
                'prodi' => $enrollment->prodi,
                'mahasiswa' => $mhs,
            ];
        });

        return ApiResponse::success($data, 'Berhasil mengambil data Mahasiswa per Angkatan Kelas');
    }

    public function mataKuliah(string $id)
    {
        $angkatanKelas = AngkatanKelas::find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data Angkatan Kelas tidak ditemukan', 404);
        }

        $mkAk = MataKuliahAngkatanKelas::with([
            'enrollmentMataKuliah.mataKuliah.kurikulum',
            'enrollmentMataKuliah.mataKuliah.semesterKurikulum',
            'enrollmentMataKuliah.tahunAkademik',
            'enrollmentMataKuliah.dosen',
            'dosen',
        ])->where('angkatan_kelas_id', $id)->get();

        $data = $mkAk->map(function ($item) {
            $matkul = $item->enrollmentMataKuliah?->mataKuliah;
            $emk = $item->enrollmentMataKuliah;
            $dosenObj = $item->dosen ?? $emk?->dosen;
            $dosenId = $item->dosen_id ?? $emk?->dosen_id;
            $dosenName = $dosenObj?->name ?? $dosenObj?->nama;

            return [
                'id' => $matkul?->id,
                'mata_kuliah_angkatan_kelas_id' => $item->id,
                'enrollment_mata_kuliah_id' => $item->enrollment_mata_kuliah_id,
                'angkatan_kelas_id' => $item->angkatan_kelas_id,
                'kode_mata_kuliah' => $matkul?->kode_mata_kuliah,
                'nama_mata_kuliah' => $matkul?->nama_mata_kuliah,
                'sks' => $matkul?->sks,
                'semester' => $matkul?->semester,
                'semester_kurikulum_id' => $matkul?->semester_kurikulum_id,
                'id_kurikulum' => $matkul?->id_kurikulum,
                'kurikulum' => $matkul?->kurikulum,
                'tahun_akademik_id' => $emk?->tahun_akademik_id,
                'tahun_akademik' => $emk?->tahunAkademik,
                'dosen_id' => $dosenId,
                'dosen' => $dosenName,
                'dosen_pengampu' => $dosenName,
                'dosen_detail' => $dosenObj,
                'evidence' => $emk?->evidence,
                'mata_kuliah' => $matkul,
                'enrollment_mata_kuliah' => $emk,
            ];
        });

        return ApiResponse::success($data, 'Berhasil mengambil data Mata Kuliah per Angkatan Kelas');
    }

    /**
     * Menugaskan mata kuliah dan dosen pengampu langsung ke satu angkatan kelas
     * tanpa menduplikasi enrollment_mata_kuliah maupun menimpa dosen kelas lain.
     */
    public function storeMataKuliah(Request $request, string $id)
    {
        $angkatanKelas = AngkatanKelas::with(['angkatan', 'tahunAkademik'])->find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data Angkatan Kelas tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'mata_kuliah_id' => ['required', 'integer', 'exists:mata_kuliah,id'],
            'dosen_id' => ['nullable', 'integer', 'exists:users,id'],
            'allow_cross_kurikulum' => ['sometimes', 'boolean'],
        ]);

        $mataKuliah = MataKuliah::findOrFail($validated['mata_kuliah_id']);
        $allowCrossKurikulum = (bool) ($validated['allow_cross_kurikulum'] ?? false);
        $effectiveKurikulumId = $angkatanKelas->resolveEffectiveKurikulumId();

        if (! $allowCrossKurikulum && $effectiveKurikulumId !== null && (int) $mataKuliah->id_kurikulum !== $effectiveKurikulumId) {
            return ApiResponse::validationError([
                'mata_kuliah_id' => ['Mata kuliah tidak termasuk dalam kurikulum yang ditetapkan untuk angkatan/kelas ini.'],
            ], 'Validasi gagal');
        }

        $enrollment = EnrollmentMataKuliah::firstOrCreate([
            'tahun_akademik_id' => $angkatanKelas->tahun_akademik_id,
            'mata_kuliah_id' => $mataKuliah->id,
        ]);

        $duplicate = MataKuliahAngkatanKelas::where('enrollment_mata_kuliah_id', $enrollment->id)
            ->where('angkatan_kelas_id', $angkatanKelas->id)
            ->exists();

        if ($duplicate) {
            return ApiResponse::validationError([
                'mata_kuliah_id' => ['Mata kuliah ini sudah ditugaskan pada kelas tersebut.'],
            ], 'Mata kuliah sudah terdaftar di kelas ini');
        }

        $mkAk = MataKuliahAngkatanKelas::create([
            'enrollment_mata_kuliah_id' => $enrollment->id,
            'angkatan_kelas_id' => $angkatanKelas->id,
            'dosen_id' => $validated['dosen_id'] ?? null,
        ]);

        $mkAk->load([
            'enrollmentMataKuliah.mataKuliah.kurikulum',
            'enrollmentMataKuliah.tahunAkademik',
            'angkatanKelas.kelas',
            'dosen',
        ]);

        return ApiResponse::success($mkAk, 'Mata kuliah dan dosen pengampu berhasil ditugaskan ke kelas', 201);
    }

    /**
     * Sinkronkan otomatis seluruh mata kuliah dari kurikulum angkatan/kelas sesuai semester berjalan.
     */
    public function syncMataKuliah(string $id)
    {
        $angkatanKelas = AngkatanKelas::with(['angkatan', 'tahunAkademik', 'kelas', 'kurikulum'])->find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data Angkatan Kelas tidak ditemukan', 404);
        }

        $kurikulumId = $angkatanKelas->resolveEffectiveKurikulumId();
        if ($kurikulumId === null) {
            return ApiResponse::error('Angkatan/kelas ini belum memiliki kurikulum yang ditetapkan.', 422);
        }

        $createdCount = DB::transaction(
            fn (): int => KenaikanTingkatService::syncKurikulumMataKuliahForClass($angkatanKelas)
        );

        $totalCourses = MataKuliahAngkatanKelas::where('angkatan_kelas_id', $angkatanKelas->id)->count();

        return ApiResponse::success([
            'angkatan_kelas_id' => $angkatanKelas->id,
            'id_kurikulum' => $kurikulumId,
            'mata_kuliah_ditambahkan' => $createdCount,
            'total_mata_kuliah' => $totalCourses,
        ], $createdCount > 0
            ? "Berhasil menyinkronkan {$createdCount} mata kuliah dari kurikulum ke kelas."
            : 'Seluruh mata kuliah kurikulum untuk semester berjalan sudah tersinkron di kelas ini.');
    }

    /**
     * Menambahkan mahasiswa ke kelas secara satuan (mahasiswa baru / sudah ada) maupun bulk (array).
     */
    public function storeMahasiswa(Request $request, string $id)
    {
        $angkatanKelas = AngkatanKelas::with(['angkatan', 'prodi', 'tahunAkademik', 'kelas'])->find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data Angkatan Kelas tidak ditemukan', 404);
        }

        $validated = $request->validate([
            'mahasiswa_id' => ['nullable', 'integer', 'exists:data_mahasiswa,id'],
            'mahasiswa_ids' => ['nullable', 'array'],
            'mahasiswa_ids.*' => ['integer', 'exists:data_mahasiswa,id'],
            'nim' => ['nullable', 'string', 'max:30'],
            'nama_mahasiswa' => ['nullable', 'string', 'max:255'],
            'jenis_pendaftaran' => ['nullable', 'string', 'in:baru,transfer,asing'],
            'kewarganegaraan' => ['nullable', 'string', 'in:WNI,WNA'],
            'negara' => ['nullable', 'string', 'max:255'],
            'asal_sekolah_pt' => ['nullable', 'string', 'max:255'],
            'mahasiswa' => ['nullable', 'array', 'min:1'],
            'mahasiswa.*.nim' => ['required_with:mahasiswa', 'string', 'max:30'],
            'mahasiswa.*.nama_mahasiswa' => ['required_with:mahasiswa', 'string', 'max:255'],
            'mahasiswa.*.jenis_pendaftaran' => ['nullable', 'string', 'in:baru,transfer,asing'],
            'mahasiswa.*.kewarganegaraan' => ['nullable', 'string', 'in:WNI,WNA'],
            'mahasiswa.*.negara' => ['nullable', 'string', 'max:255'],
            'mahasiswa.*.asal_sekolah_pt' => ['nullable', 'string', 'max:255'],
        ]);

        $existingIds = collect($validated['mahasiswa_ids'] ?? [])
            ->when(! empty($validated['mahasiswa_id']), fn ($c) => $c->push((int) $validated['mahasiswa_id']))
            ->map(fn ($val) => (int) $val)
            ->unique()
            ->values();

        $newRows = [];
        if (! empty($validated['mahasiswa'])) {
            $newRows = $validated['mahasiswa'];
        } elseif (! empty($validated['nim']) || ! empty($validated['nama_mahasiswa'])) {
            if (empty($validated['nim']) || empty($validated['nama_mahasiswa'])) {
                return ApiResponse::validationError([
                    'nim' => empty($validated['nim']) ? ['NIM mahasiswa wajib diisi.'] : [],
                    'nama_mahasiswa' => empty($validated['nama_mahasiswa']) ? ['Nama mahasiswa wajib diisi.'] : [],
                ], 'Validasi gagal');
            }
            $newRows[] = [
                'nim' => $validated['nim'],
                'nama_mahasiswa' => $validated['nama_mahasiswa'],
                'jenis_pendaftaran' => $validated['jenis_pendaftaran'] ?? 'baru',
                'kewarganegaraan' => $validated['kewarganegaraan'] ?? 'WNI',
                'negara' => $validated['negara'] ?? null,
                'asal_sekolah_pt' => $validated['asal_sekolah_pt'] ?? null,
            ];
        }

        if ($existingIds->isEmpty() && empty($newRows)) {
            return ApiResponse::validationError([
                'mahasiswa' => ['Pilih mahasiswa yang sudah ada atau isi data mahasiswa baru.'],
            ], 'Tidak ada data mahasiswa untuk ditambahkan');
        }

        $result = $this->processMahasiswaEnrollment($angkatanKelas, $existingIds->all(), $newRows);

        if ($result['added_count'] === 0 && ! empty($result['errors'])) {
            return ApiResponse::validationError([
                'mahasiswa' => $result['errors'],
            ], $result['errors'][0]);
        }

        $message = $result['added_count'] > 0
            ? "Berhasil menambahkan {$result['added_count']} mahasiswa ke kelas."
            : 'Seluruh mahasiswa yang dipilih sudah terdaftar di kelas ini.';

        if ($result['skipped_count'] > 0 && $result['added_count'] > 0) {
            $message .= " ({$result['skipped_count']} dilewati karena sudah terdaftar)";
        }

        return ApiResponse::success($result, $message, $result['added_count'] > 0 ? 201 : 200);
    }

    /**
     * Import bulk mahasiswa ke kelas melalui file Excel (.xlsx) atau CSV (.csv).
     */
    public function importMahasiswa(Request $request, string $id, SpreadsheetService $spreadsheetService)
    {
        $angkatanKelas = AngkatanKelas::with(['angkatan', 'prodi', 'tahunAkademik', 'kelas'])->find($id);

        if (! $angkatanKelas) {
            return ApiResponse::error('Data Angkatan Kelas tidak ditemukan', 404);
        }

        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['xlsx', 'csv', 'tsv', 'txt'], true)) {
            return ApiResponse::error('Format file tidak didukung. Harap unggah file .xlsx atau .csv', 422);
        }

        try {
            $parsedRows = $spreadsheetService->parse($file);
        } catch (Exception $e) {
            return ApiResponse::error('Gagal membaca file: '.$e->getMessage(), 422);
        }

        if (empty($parsedRows)) {
            return ApiResponse::error('File kosong atau tidak memiliki baris data mahasiswa.', 422);
        }

        $normalizedRows = [];
        foreach ($parsedRows as $row) {
            $nim = trim((string) ($row['nim'] ?? $row['no_induk'] ?? $row['nomor_induk'] ?? ''));
            $nama = trim((string) ($row['nama_mahasiswa'] ?? $row['nama'] ?? $row['nama_lengkap'] ?? ''));
            if ($nim === '' && $nama === '') {
                continue;
            }

            $jenisRaw = strtolower(trim((string) ($row['jenis_pendaftaran'] ?? $row['jenis'] ?? $row['kategori'] ?? 'baru')));
            $jenis = in_array($jenisRaw, ['baru', 'transfer', 'asing'], true) ? $jenisRaw : 'baru';

            $kewRaw = strtoupper(trim((string) ($row['kewarganegaraan'] ?? 'WNI')));
            $kew = in_array($kewRaw, ['WNI', 'WNA'], true) ? $kewRaw : 'WNI';

            $normalizedRows[] = [
                '_row_number' => $row['_row_number'] ?? null,
                'nim' => $nim,
                'nama_mahasiswa' => $nama,
                'jenis_pendaftaran' => $jenis,
                'kewarganegaraan' => $kew,
                'negara' => trim((string) ($row['negara'] ?? '')) ?: null,
                'asal_sekolah_pt' => trim((string) ($row['asal_sekolah_pt'] ?? $row['asal_sekolah'] ?? $row['asal'] ?? '')) ?: null,
            ];
        }

        if (empty($normalizedRows)) {
            return ApiResponse::error('Tidak ditemukan baris mahasiswa yang valid. Pastikan kolom nim dan nama_mahasiswa tersedia.', 422);
        }

        $result = $this->processMahasiswaEnrollment($angkatanKelas, [], $normalizedRows);

        if ($result['added_count'] === 0 && ! empty($result['errors'])) {
            return ApiResponse::validationError([
                'file' => $result['errors'],
            ], $result['errors'][0]);
        }

        $message = "Import selesai: {$result['added_count']} mahasiswa ditambahkan ke kelas.";
        if ($result['skipped_count'] > 0) {
            $message .= " ({$result['skipped_count']} sudah terdaftar/dilewati)";
        }

        return ApiResponse::success($result, $message, $result['added_count'] > 0 ? 201 : 200);
    }

    /**
     * Mengeluarkan satu mahasiswa dari kelas ini (hapus enrollment kelas & status terkait tanpa menghapus master mahasiswa).
     */
    public function destroyMahasiswa(string $id, string $enrollmentId)
    {
        $enrollment = EnrollmentKelas::where('id', $enrollmentId)
            ->where('angkatan_kelas_id', $id)
            ->first();

        if (! $enrollment) {
            return ApiResponse::error('Data enrollment mahasiswa pada kelas ini tidak ditemukan', 404);
        }

        DB::transaction(function () use ($enrollment): void {
            $statusIds = StatusMahasiswa::where('id_enrollment_mahasiswa_angkatan_kelas', $enrollment->id)->pluck('id');

            if ($statusIds->isNotEmpty()) {
                DB::table('data_mahasiswa')
                    ->whereIn('id_status_terkini', $statusIds)
                    ->update(['id_status_terkini' => null]);

                DB::table('riwayat_status_mahasiswa')
                    ->whereIn('id_status', $statusIds)
                    ->delete();

                StatusMahasiswa::whereIn('id', $statusIds)->delete();
            }

            $enrollment->delete();
        });

        return ApiResponse::success(null, 'Mahasiswa berhasil dikeluarkan dari kelas');
    }

    /**
     * Proses enroll mahasiswa (lama & baru) secara transaksional ke dalam angkatan_kelas.
     *
     * @param  array<int, int>  $existingIds
     * @param  array<int, array<string, mixed>>  $newRows
     * @return array{added_count: int, created_mahasiswa_count: int, skipped_count: int, enrollment_ids: array<int, int>, errors: array<int, string>}
     */
    protected function processMahasiswaEnrollment(AngkatanKelas $angkatanKelas, array $existingIds, array $newRows): array
    {
        $addedCount = 0;
        $createdMahasiswaCount = 0;
        $skippedCount = 0;
        $enrollmentIds = [];
        $errors = [];

        $tahunMasukDefault = (int) ($angkatanKelas->angkatan?->angkatan ?? date('Y'));
        $prodiId = (int) $angkatanKelas->prodi_id;
        $taId = (int) $angkatanKelas->tahun_akademik_id;

        DB::transaction(function () use (
            $angkatanKelas,
            $existingIds,
            $newRows,
            $tahunMasukDefault,
            $prodiId,
            $taId,
            &$addedCount,
            &$createdMahasiswaCount,
            &$skippedCount,
            &$enrollmentIds,
            &$errors
        ): void {
            $studentsToEnroll = collect();

            if (! empty($existingIds)) {
                $studentsToEnroll = Mahasiswa::whereIn('id', $existingIds)->get();
            }

            foreach ($newRows as $idx => $row) {
                $rowLabel = isset($row['_row_number']) ? "Baris {$row['_row_number']}" : 'Baris '.($idx + 1);
                $nimDigits = preg_replace('/\D+/', '', (string) ($row['nim'] ?? ''));
                $nama = trim((string) ($row['nama_mahasiswa'] ?? ''));

                if ($nimDigits === '' || $nama === '') {
                    $errors[] = "{$rowLabel}: NIM dan Nama Mahasiswa wajib diisi (NIM hanya boleh angka/titik).";

                    continue;
                }

                $nimInt = (int) $nimDigits;
                $mhs = Mahasiswa::where('nim', $nimInt)->first();

                if (! $mhs) {
                    $mhs = Mahasiswa::create([
                        'nim' => $nimInt,
                        'id_prodi' => $prodiId,
                        'nama_mahasiswa' => $nama,
                        'tahun_masuk' => $tahunMasukDefault,
                        'jenis_pendaftaran' => $row['jenis_pendaftaran'] ?? 'baru',
                        'kewarganegaraan' => $row['kewarganegaraan'] ?? 'WNI',
                        'negara' => ($row['kewarganegaraan'] ?? 'WNI') === 'WNA' ? ($row['negara'] ?? 'Asing') : null,
                        'asal_sekolah_pt' => $row['asal_sekolah_pt'] ?? null,
                    ]);
                    $createdMahasiswaCount++;
                }

                $studentsToEnroll->push($mhs);
            }

            foreach ($studentsToEnroll->unique('id') as $mhs) {
                $existingEnrollment = EnrollmentKelas::where('id_mahasiswa', $mhs->id)
                    ->where('angkatan_kelas_id', $angkatanKelas->id)
                    ->first();

                if ($existingEnrollment) {
                    $skippedCount++;

                    continue;
                }

                $enrollment = EnrollmentKelas::create([
                    'id_mahasiswa' => $mhs->id,
                    'angkatan_kelas_id' => $angkatanKelas->id,
                    'prodi_id' => $prodiId,
                ]);

                $status = StatusMahasiswa::create([
                    'id_enrollment_mahasiswa_angkatan_kelas' => $enrollment->id,
                    'status' => 'Aktif',
                ]);

                DB::table('riwayat_status_mahasiswa')->insert([
                    'id_mahasiswa' => $mhs->id,
                    'id_status' => $status->id,
                    'id_tahun_akademik' => $taId,
                    'keterangan' => 'Terdaftar di kelas '.($angkatanKelas->kelas?->kelas ?? $angkatanKelas->id),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($mhs->id_status_terkini === null || $angkatanKelas->tahunAkademik?->is_active) {
                    $mhs->update(['id_status_terkini' => $status->id]);
                }

                $enrollmentIds[] = $enrollment->id;
                $addedCount++;
            }
        });

        return [
            'added_count' => $addedCount,
            'created_mahasiswa_count' => $createdMahasiswaCount,
            'skipped_count' => $skippedCount,
            'enrollment_ids' => $enrollmentIds,
            'errors' => $errors,
        ];
    }

    protected function appendSemesterMeta(AngkatanKelas $ak): AngkatanKelas
    {
        if ($ak->angkatan && $ak->tahunAkademik) {
            $semester = KenaikanTingkatService::hitungSemesterAngkatan((int) $ak->angkatan->angkatan, $ak->tahunAkademik);
            $ak->setAttribute('semester_ke', $semester >= 1 ? $semester : null);
            $ak->setAttribute('tingkat', $semester >= 1 ? KenaikanTingkatService::hitungTingkat($semester) : null);
        } else {
            $ak->setAttribute('semester_ke', null);
            $ak->setAttribute('tingkat', null);
        }

        return $ak;
    }
}
