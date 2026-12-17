<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\Angkatan;
use App\Models\AngkatanKelas;
use App\Models\EnrollmentKelas;
use App\Models\Kurikulum;
use App\Models\Mahasiswa;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use App\Models\StatusMahasiswa;
use App\Models\TahunAkademik;
use App\Services\KenaikanTingkatService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AngkatanController extends Controller
{
    public function index(Request $request)
    {
        try {
            $query = Angkatan::with(['kurikulum.prodi']);

            if ($request->filled('id_kurikulum')) {
                $query->where('id_kurikulum', $request->query('id_kurikulum'));
            }

            $activeTa = TahunAkademik::where('is_active', true)->first();
            $latestAngkatanYear = (int) Angkatan::max('angkatan');

            // Mendukung paginasi jika ada parameter ?per_page=10, atau tampilkan semua
            if ($request->has('per_page') || $request->has('page')) {
                $perPage = $request->get('per_page', 10);
                /** @var LengthAwarePaginator $paginator */
                $paginator = $query->paginate($perPage);
                $paginator->getCollection()->transform(fn (Angkatan $a) => $this->appendCohortProgress($a, $activeTa, $latestAngkatanYear));

                return ApiResponse::success($paginator, 'Berhasil mendapatkan data angkatan');
            }

            $angkatan = $query->get()->map(fn (Angkatan $a) => $this->appendCohortProgress($a, $activeTa, $latestAngkatanYear));

            return ApiResponse::success($angkatan, 'Berhasil mendapatkan data angkatan');
        } catch (\Exception $e) {
            return ApiResponse::error('Gagal memuat data angkatan: '.$e->getMessage(), 500);
        }
    }

    public function store(Request $request)
    {
        try {
            if (! $request->has('id_kurikulum') && $request->has('kurikulum_id')) {
                $request->merge(['id_kurikulum' => $request->input('kurikulum_id')]);
            }

            $validated = $request->validate([
                'angkatan' => 'required|integer|unique:angkatan,angkatan',
                'id_kurikulum' => 'nullable|integer|exists:kurikulum,id',
                'jumlah_pendaftar' => 'nullable|integer|min:0',
            ]);

            $angkatan = Angkatan::create($validated);
            $angkatan->load('kurikulum.prodi');

            return ApiResponse::success($angkatan, 'Angkatan berhasil ditambahkan', 201);
        } catch (ValidationException $e) {
            return ApiResponse::validationError($e->errors(), 'Validasi gagal');
        } catch (\Exception $e) {
            return ApiResponse::error('Gagal menambahkan angkatan: '.$e->getMessage(), 500);
        }
    }

    public function show($id)
    {
        $angkatan = Angkatan::with(['kurikulum.prodi'])->find($id);

        if (! $angkatan) {
            return ApiResponse::error('Data angkatan tidak ditemukan', 404);
        }

        $activeTa = TahunAkademik::where('is_active', true)->first();
        $latestAngkatanYear = (int) Angkatan::max('angkatan');

        return ApiResponse::success(
            $this->appendCohortProgress($angkatan, $activeTa, $latestAngkatanYear),
            'Detail angkatan berhasil ditemukan'
        );
    }

    public function update(Request $request, $id)
    {
        $angkatan = Angkatan::find($id);

        if (! $angkatan) {
            return ApiResponse::error('Data angkatan tidak ditemukan', 404);
        }

        try {
            if (! $request->has('id_kurikulum') && $request->has('kurikulum_id')) {
                $request->merge(['id_kurikulum' => $request->input('kurikulum_id')]);
            }

            $validated = $request->validate([
                'angkatan' => 'required|integer|unique:angkatan,angkatan,'.$id,
                'id_kurikulum' => 'sometimes|nullable|integer|exists:kurikulum,id',
                'jumlah_pendaftar' => 'sometimes|nullable|integer|min:0',
            ]);

            $angkatan->update($validated);
            $angkatan->load('kurikulum.prodi');

            return ApiResponse::success($angkatan, 'Angkatan berhasil diperbarui');
        } catch (ValidationException $e) {
            return ApiResponse::validationError($e->errors(), 'Validasi gagal');
        } catch (\Exception $e) {
            return ApiResponse::error('Gagal memperbarui angkatan: '.$e->getMessage(), 500);
        }
    }

    /**
     * Menetapkan atau mengganti kurikulum untuk suatu angkatan (beserta sinkronisasi opsional ke angkatan_kelas).
     */
    public function assignKurikulum(Request $request, string $id)
    {
        $angkatan = Angkatan::find($id);

        if (! $angkatan) {
            return ApiResponse::error('Data angkatan tidak ditemukan', 404);
        }

        if (! $request->has('id_kurikulum') && $request->has('kurikulum_id')) {
            $request->merge(['id_kurikulum' => $request->input('kurikulum_id')]);
        }

        $validated = $request->validate([
            'id_kurikulum' => ['nullable', 'integer', 'exists:kurikulum,id'],
            'sync_angkatan_kelas' => ['sometimes', 'boolean'],
        ]);

        $syncClasses = (bool) ($validated['sync_angkatan_kelas'] ?? true);
        $kurikulumId = $validated['id_kurikulum'] ?? null;
        $syncedCount = 0;
        $enrolledCourseCount = 0;

        DB::transaction(function () use ($angkatan, $kurikulumId, $syncClasses, &$syncedCount, &$enrolledCourseCount): void {
            $angkatan->update(['id_kurikulum' => $kurikulumId]);

            if ($syncClasses) {
                $classQuery = AngkatanKelas::where('angkatan_id', $angkatan->id);

                if ($kurikulumId !== null) {
                    $kurikulum = Kurikulum::find($kurikulumId);
                    if ($kurikulum?->id_prodi) {
                        $classQuery->where('prodi_id', $kurikulum->id_prodi);
                    }
                }

                $syncedClasses = (clone $classQuery)->with(['angkatan', 'tahunAkademik'])->get();
                $syncedCount = $classQuery->update(['id_kurikulum' => $kurikulumId]);

                if ($kurikulumId !== null) {
                    $activeTaId = TahunAkademik::where('is_active', true)->value('id');
                    foreach ($syncedClasses as $ak) {
                        if ($activeTaId !== null && (int) $ak->tahun_akademik_id !== (int) $activeTaId) {
                            continue;
                        }
                        $ak->id_kurikulum = $kurikulumId;
                        $enrolledCourseCount += KenaikanTingkatService::syncKurikulumMataKuliahForClass($ak);
                    }
                }
            }
        });

        $angkatan->refresh()->load('kurikulum.prodi');
        $activeTa = TahunAkademik::where('is_active', true)->first();
        $latestAngkatanYear = (int) Angkatan::max('angkatan');

        return ApiResponse::success([
            'angkatan' => $this->appendCohortProgress($angkatan, $activeTa, $latestAngkatanYear),
            'synced_angkatan_kelas_count' => $syncedCount,
            'enrolled_mata_kuliah_count' => $enrolledCourseCount,
        ], 'Kurikulum angkatan berhasil diperbarui');
    }

    public function destroy($id)
    {
        $angkatan = Angkatan::find($id);

        if (! $angkatan) {
            return ApiResponse::error('Data angkatan tidak ditemukan', 404);
        }

        try {
            DB::transaction(function () use ($angkatan): void {
                $angkatanKelasIds = AngkatanKelas::where('angkatan_id', $angkatan->id)->pluck('id');
                $mahasiswaIds = Mahasiswa::where('tahun_masuk', $angkatan->angkatan)->pluck('id');

                $enrollmentIds = EnrollmentKelas::query()
                    ->when(
                        $angkatanKelasIds->isNotEmpty() || $mahasiswaIds->isNotEmpty(),
                        function ($q) use ($angkatanKelasIds, $mahasiswaIds) {
                            $q->where(function ($sub) use ($angkatanKelasIds, $mahasiswaIds) {
                                if ($angkatanKelasIds->isNotEmpty()) {
                                    $sub->whereIn('angkatan_kelas_id', $angkatanKelasIds);
                                }
                                if ($mahasiswaIds->isNotEmpty()) {
                                    $sub->orWhereIn('id_mahasiswa', $mahasiswaIds);
                                }
                            });
                        },
                        fn ($q) => $q->whereRaw('1 = 0')
                    )
                    ->pluck('id');

                $statusIds = $enrollmentIds->isNotEmpty()
                    ? StatusMahasiswa::whereIn('id_enrollment_mahasiswa_angkatan_kelas', $enrollmentIds)->pluck('id')
                    : collect();

                $mkAkIds = $angkatanKelasIds->isNotEmpty()
                    ? MataKuliahAngkatanKelas::whereIn('angkatan_kelas_id', $angkatanKelasIds)->pluck('id')
                    : collect();

                // 1. Hapus nilai & relasi mata kuliah per kelas
                if ($mkAkIds->isNotEmpty() || $mahasiswaIds->isNotEmpty()) {
                    NilaiMahasiswa::query()
                        ->where(function ($q) use ($mkAkIds, $mahasiswaIds) {
                            if ($mkAkIds->isNotEmpty()) {
                                $q->whereIn('mata_kuliah_angkatan_kelas_id', $mkAkIds);
                            }
                            if ($mahasiswaIds->isNotEmpty()) {
                                $q->orWhereIn('mahasiswa_id', $mahasiswaIds);
                            }
                        })
                        ->delete();
                }

                if ($mkAkIds->isNotEmpty()) {
                    MataKuliahAngkatanKelas::whereIn('id', $mkAkIds)->delete();
                }

                // 2. Lepas referensi status terkini & hapus riwayat status / status / enrollment kelas
                if ($statusIds->isNotEmpty()) {
                    DB::table('data_mahasiswa')
                        ->whereIn('id_status_terkini', $statusIds)
                        ->update(['id_status_terkini' => null]);
                }

                if ($mahasiswaIds->isNotEmpty()) {
                    DB::table('data_mahasiswa')
                        ->whereIn('id', $mahasiswaIds)
                        ->update(['id_status_terkini' => null]);
                }

                if ($statusIds->isNotEmpty() || $mahasiswaIds->isNotEmpty()) {
                    DB::table('riwayat_status_mahasiswa')
                        ->where(function ($q) use ($statusIds, $mahasiswaIds) {
                            if ($statusIds->isNotEmpty()) {
                                $q->whereIn('id_status', $statusIds);
                            }
                            if ($mahasiswaIds->isNotEmpty()) {
                                $q->orWhereIn('id_mahasiswa', $mahasiswaIds);
                            }
                        })
                        ->delete();
                }

                if ($statusIds->isNotEmpty()) {
                    StatusMahasiswa::whereIn('id', $statusIds)->delete();
                }

                if ($enrollmentIds->isNotEmpty()) {
                    EnrollmentKelas::whereIn('id', $enrollmentIds)->delete();
                }

                // 3. Hapus prestasi, kegiatan, evidence & data mahasiswa pada angkatan ini
                if ($mahasiswaIds->isNotEmpty()) {
                    $prestasiIds = DB::table('prestasi_mahasiswa')
                        ->whereIn('id_mahasiswa', $mahasiswaIds)
                        ->pluck('id');
                    if ($prestasiIds->isNotEmpty()) {
                        DB::table('evidence_prestasi_mahasiswa')
                            ->whereIn('id_prestasi_mahasiswa', $prestasiIds)
                            ->delete();
                        DB::table('prestasi_mahasiswa')
                            ->whereIn('id', $prestasiIds)
                            ->delete();
                    }

                    $kegiatanIds = DB::table('kegiatan_mahasiswa')
                        ->whereIn('mahasiswa_id', $mahasiswaIds)
                        ->pluck('id');
                    if ($kegiatanIds->isNotEmpty()) {
                        DB::table('evidence_kegiatan_mahasiswa')
                            ->whereIn('id_kegiatan', $kegiatanIds)
                            ->delete();
                        DB::table('kegiatan_mahasiswa')
                            ->whereIn('id', $kegiatanIds)
                            ->delete();
                    }

                    Mahasiswa::whereIn('id', $mahasiswaIds)->delete();
                }

                // 4. Hapus kelas-angkatan & angkatan
                if ($angkatanKelasIds->isNotEmpty()) {
                    AngkatanKelas::whereIn('id', $angkatanKelasIds)->delete();
                }

                $angkatan->delete();
            });

            return ApiResponse::success(null, 'Angkatan berhasil dihapus');
        } catch (\Exception $e) {
            return ApiResponse::error('Gagal menghapus angkatan: '.$e->getMessage(), 500);
        }
    }

    protected function appendCohortProgress(Angkatan $angkatan, ?TahunAkademik $activeTa, ?int $latestAngkatanYear = null): Angkatan
    {
        $maxYear = $latestAngkatanYear ?? (int) Angkatan::max('angkatan');
        $isAngkatanTerbaru = (int) $angkatan->angkatan >= $maxYear;

        $resolvedMax = (new KenaikanTingkatService)->resolveMaxSemester($angkatan->kurikulum, 8);
        $maxSemester = ($resolvedMax >= 6 && $resolvedMax <= 8) ? $resolvedMax : 8;

        if (! $activeTa) {
            $angkatan->setAttribute('semester_aktif', null);
            $angkatan->setAttribute('tingkat_aktif', null);
            $angkatan->setAttribute('max_semester', $maxSemester);
            $angkatan->setAttribute('is_lulus', false);
            $angkatan->setAttribute('status_angkatan', 'Belum Mulai');
            $angkatan->setAttribute('is_angkatan_terbaru', $isAngkatanTerbaru);
            $angkatan->setAttribute('can_add_kelas', $isAngkatanTerbaru);

            return $angkatan;
        }

        $semester = KenaikanTingkatService::hitungSemesterAngkatan((int) $angkatan->angkatan, $activeTa);
        $isLulus = $semester > $maxSemester;

        if ($isLulus) {
            $semesterAktif = null;
            $tingkatAktif = null;
            $statusAngkatan = 'Lulus';
        } elseif ($semester >= 1) {
            $semesterAktif = $semester;
            $tingkatAktif = KenaikanTingkatService::hitungTingkat($semester);
            $statusAngkatan = 'Aktif';
        } else {
            $semesterAktif = null;
            $tingkatAktif = null;
            $statusAngkatan = 'Belum Mulai';
        }

        $angkatan->setAttribute('semester_aktif', $semesterAktif);
        $angkatan->setAttribute('tingkat_aktif', $tingkatAktif);
        $angkatan->setAttribute('max_semester', $maxSemester);
        $angkatan->setAttribute('is_lulus', $isLulus);
        $angkatan->setAttribute('status_angkatan', $statusAngkatan);
        $angkatan->setAttribute('is_angkatan_terbaru', $isAngkatanTerbaru);
        $angkatan->setAttribute('can_add_kelas', $isAngkatanTerbaru && ! $isLulus && ($tingkatAktif === null || $tingkatAktif <= 1));

        return $angkatan;
    }
}
