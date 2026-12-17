<?php

namespace App\Services;

use App\Models\AngkatanKelas;
use App\Models\EnrollmentKelas;
use App\Models\EnrollmentMataKuliah;
use App\Models\Kelas;
use App\Models\Kurikulum;
use App\Models\MataKuliah;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\SemesterKurikulum;
use App\Models\StatusMahasiswa;
use App\Models\TahunAkademik;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class KenaikanTingkatService
{
    /**
     * Status mahasiswa yang tidak lagi dipromosikan ke semester berikutnya.
     *
     * @var array<int, string>
     */
    private const TERMINAL_STATUSES = [
        'lulus',
        'drop out',
        'do',
        'mengundurkan diri',
        'keluar',
        'meninggal',
    ];

    /**
     * Ekstrak tahun awal 4-digit dari format tahun akademik (misal "2026/2027" -> 2026).
     */
    public static function parseStartYear(string $tahun): int
    {
        if (preg_match('/\b(19\d{2}|20\d{2}|21\d{2})\b/', $tahun, $matches)) {
            return (int) $matches[1];
        }

        return (int) substr($tahun, 0, 4);
    }

    /**
     * Hitung semester berjalan suatu angkatan pada tahun akademik tertentu.
     *
     * Contoh:
     * - Angkatan 2026 pada 2026/2027 Ganjil -> Semester 1
     * - Angkatan 2026 pada 2026/2027 Genap  -> Semester 2
     * - Angkatan 2026 pada 2027/2028 Ganjil -> Semester 3
     */
    public static function hitungSemesterAngkatan(int $tahunAngkatan, TahunAkademik $tahunAkademik): int
    {
        $startYear = self::parseStartYear((string) $tahunAkademik->tahun);
        $offset = strtolower((string) $tahunAkademik->semester) === 'genap' ? 2 : 1;

        return (($startYear - $tahunAngkatan) * 2) + $offset;
    }

    /**
     * Hitung tingkat kelas (1..N) dari nomor semester (1..N).
     */
    public static function hitungTingkat(int $semester): int
    {
        if ($semester < 1) {
            return 0;
        }

        return intdiv($semester + 1, 2);
    }

    /**
     * Hitung urutan kronologis integer untuk membandingkan dua tahun akademik.
     */
    public static function chronologicalOrder(TahunAkademik $tahunAkademik): int
    {
        $startYear = self::parseStartYear((string) $tahunAkademik->tahun);
        $semesterOrder = match (strtolower((string) $tahunAkademik->semester)) {
            'ganjil' => 1,
            'genap' => 2,
            default => 3,
        };

        return ($startYear * 10) + $semesterOrder;
    }

    /**
     * Cari Tahun Akademik sumber (periode tepat sebelumnya secara kronologis).
     */
    public function resolvePreviousTahunAkademik(TahunAkademik $targetTa): ?TahunAkademik
    {
        $targetStart = self::parseStartYear((string) $targetTa->tahun);
        $isGenap = strtolower((string) $targetTa->semester) === 'genap';

        $expectedYear = $isGenap
            ? "{$targetStart}/".($targetStart + 1)
            : ($targetStart - 1)."/{$targetStart}";
        $expectedShortYear = $isGenap ? (string) $targetStart : (string) ($targetStart - 1);
        $expectedSemester = $isGenap ? 'Ganjil' : 'Genap';

        $exact = TahunAkademik::query()
            ->where('semester', $expectedSemester)
            ->whereIn('tahun', [$expectedYear, $expectedShortYear])
            ->first();

        if ($exact && $exact->id !== $targetTa->id) {
            return $exact;
        }

        $targetOrder = self::chronologicalOrder($targetTa);

        return TahunAkademik::query()
            ->where('id', '!=', $targetTa->id)
            ->whereHas('angkatanKelas')
            ->get()
            ->filter(fn (TahunAkademik $ta) => self::chronologicalOrder($ta) < $targetOrder)
            ->sortByDesc(fn (TahunAkademik $ta) => self::chronologicalOrder($ta))
            ->first();
    }

    /**
     * Tentukan nama kelas pada tingkat berikutnya (misal TI-1A -> TI-2A saat tingkat naik 1 -> 2).
     */
    public static function resolveNextKelasName(string $namaKelas, int $currentTingkat, int $nextTingkat): string
    {
        if ($nextTingkat === $currentTingkat || $currentTingkat < 1 || $nextTingkat < 1) {
            return $namaKelas;
        }

        $delimitedPattern = '/(?<=[-_\s])'.preg_quote((string) $currentTingkat, '/').'(?=[A-Za-z\-_\s]|$)/';
        $replaced = preg_replace($delimitedPattern, (string) $nextTingkat, $namaKelas, 1, $count);
        if ($count > 0 && is_string($replaced)) {
            return $replaced;
        }

        $compactPattern = '/(?<=[^\d])'.preg_quote((string) $currentTingkat, '/').'(?=[A-Za-z]|$)/';
        $replaced = preg_replace($compactPattern, (string) $nextTingkat, $namaKelas, 1, $count);
        if ($count > 0 && is_string($replaced)) {
            return $replaced;
        }

        return $namaKelas;
    }

    /**
     * Tentukan batas maksimal semester untuk suatu kurikulum (default 8).
     */
    public function resolveMaxSemester(?Kurikulum $kurikulum, int $defaultMax = 8): int
    {
        if (! $kurikulum) {
            return $defaultMax;
        }

        $maxFromSemesterTable = (int) (SemesterKurikulum::where('id_kurikulum', $kurikulum->id)->max('nomor_semester') ?? 0);
        $maxFromMataKuliah = (int) (MataKuliah::where('id_kurikulum', $kurikulum->id)->max('semester') ?? 0);
        $resolved = max($maxFromSemesterTable, $maxFromMataKuliah);

        return $resolved > 0 ? $resolved : $defaultMax;
    }

    /**
     * Jalankan (atau simulasikan via dry_run) promosi kenaikan semester / tingkat otomatis
     * dari Tahun Akademik sumber ke Tahun Akademik target.
     *
     * @param  array{
     *     dry_run?: bool,
     *     angkatan_ids?: array<int, int>|null,
     *     prodi_id?: int|null,
     *     enroll_mata_kuliah?: bool,
     *     activate_target?: bool,
     *     auto_lulus?: bool,
     *     tanggal_kelulusan?: string|null,
     *     max_semester?: int|null
     * }  $options
     * @return array<string, mixed>
     */
    public function promote(TahunAkademik $targetTa, ?TahunAkademik $sourceTa = null, array $options = []): array
    {
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $enrollMataKuliah = (bool) ($options['enroll_mata_kuliah'] ?? true);
        $activateTarget = (bool) ($options['activate_target'] ?? false);
        $autoLulus = (bool) ($options['auto_lulus'] ?? true);
        $overrideMaxSemester = isset($options['max_semester']) ? (int) $options['max_semester'] : null;

        $targetStartYear = self::parseStartYear((string) $targetTa->tahun);
        $defaultGraduationDate = strtolower((string) $targetTa->semester) === 'genap'
            ? sprintf('%d-02-25', $targetStartYear + 1)
            : sprintf('%d-08-25', $targetStartYear);
        $graduationDate = ! empty($options['tanggal_kelulusan'])
            ? (string) $options['tanggal_kelulusan']
            : $defaultGraduationDate;

        $sourceTa ??= $this->resolvePreviousTahunAkademik($targetTa);

        if (! $sourceTa) {
            throw new InvalidArgumentException('Tahun akademik sumber tidak ditemukan untuk proses kenaikan tingkat.');
        }

        if ($sourceTa->id === $targetTa->id) {
            throw new InvalidArgumentException('Tahun akademik sumber dan target tidak boleh sama.');
        }

        if (self::chronologicalOrder($targetTa) <= self::chronologicalOrder($sourceTa)) {
            throw new InvalidArgumentException('Tahun akademik target harus lebih baru dibandingkan tahun akademik sumber.');
        }

        $sourceQuery = AngkatanKelas::with([
            'kelas',
            'angkatan.kurikulum',
            'prodi',
            'kurikulum',
            'enrollmentKelas.mahasiswa.statusTerkini',
            'enrollmentKelas.statusMahasiswa',
        ])->where('tahun_akademik_id', $sourceTa->id);

        if (! empty($options['angkatan_ids']) && is_array($options['angkatan_ids'])) {
            $sourceQuery->whereIn('angkatan_id', $options['angkatan_ids']);
        }

        if (! empty($options['prodi_id'])) {
            $sourceQuery->where('prodi_id', (int) $options['prodi_id']);
        }

        $sourceClasses = $sourceQuery->orderBy('angkatan_id')->orderBy('kelas_id')->get();

        $summary = [
            'dry_run' => $dryRun,
            'source_tahun_akademik' => [
                'id' => $sourceTa->id,
                'tahun' => $sourceTa->tahun,
                'semester' => $sourceTa->semester,
                'nama_tahun_akademik' => $sourceTa->nama_tahun_akademik,
            ],
            'target_tahun_akademik' => [
                'id' => $targetTa->id,
                'tahun' => $targetTa->tahun,
                'semester' => $targetTa->semester,
                'nama_tahun_akademik' => $targetTa->nama_tahun_akademik,
            ],
            'kelas_diproses' => 0,
            'kelas_dibuat' => 0,
            'mahasiswa_dipromosikan' => 0,
            'mahasiswa_dilewati' => 0,
            'mahasiswa_diluluskan' => 0,
            'mata_kuliah_ditawarkan' => 0,
            'kelas_diluluskan' => [],
            'kelas_dilewati' => [],
            'detail' => [],
        ];

        $execute = function () use (
            $sourceClasses,
            $sourceTa,
            $targetTa,
            $dryRun,
            $enrollMataKuliah,
            $activateTarget,
            $autoLulus,
            $graduationDate,
            $overrideMaxSemester,
            &$summary
        ): void {
            if (! $dryRun && $activateTarget) {
                TahunAkademik::where('id', '!=', $targetTa->id)->update(['is_active' => false]);
                $targetTa->update(['is_active' => true]);
            }

            $kurikulumCache = [];
            $maxSemesterCache = [];

            foreach ($sourceClasses as $sourceAk) {
                $angkatan = $sourceAk->angkatan;
                $sourceKelas = $sourceAk->kelas;

                if (! $angkatan || ! $sourceKelas) {
                    continue;
                }

                $sourceSemester = self::hitungSemesterAngkatan((int) $angkatan->angkatan, $sourceTa);
                $targetSemester = self::hitungSemesterAngkatan((int) $angkatan->angkatan, $targetTa);
                $sourceTingkat = self::hitungTingkat($sourceSemester);
                $targetTingkat = self::hitungTingkat($targetSemester);

                $effectiveKurikulumId = $sourceAk->resolveEffectiveKurikulumId();
                $kurikulum = null;
                if ($effectiveKurikulumId !== null) {
                    $kurikulumCache[$effectiveKurikulumId] ??= Kurikulum::find($effectiveKurikulumId);
                    $kurikulum = $kurikulumCache[$effectiveKurikulumId];
                }

                $cacheKey = $effectiveKurikulumId ?? 0;
                $maxSemesterCache[$cacheKey] ??= $overrideMaxSemester ?? $this->resolveMaxSemester($kurikulum);
                $maxSemester = $maxSemesterCache[$cacheKey];

                if ($targetSemester < 1 || $targetSemester > $maxSemester) {
                    $graduatedCount = 0;

                    if ($targetSemester > $maxSemester && $autoLulus) {
                        $graduatingEnrollments = $sourceAk->enrollmentKelas->filter(function (EnrollmentKelas $enrollment): bool {
                            $mhs = $enrollment->mahasiswa;
                            if (! $mhs || $mhs->tanggal_kelulusan !== null) {
                                return false;
                            }

                            $statusText = strtolower(trim((string) (
                                $enrollment->statusMahasiswa?->status
                                ?? $mhs->statusTerkini?->status
                                ?? 'Aktif'
                            )));

                            return ! in_array($statusText, self::TERMINAL_STATUSES, true);
                        });

                        if (! $dryRun) {
                            $now = now();
                            foreach ($graduatingEnrollments as $enrollment) {
                                $mhs = $enrollment->mahasiswa;
                                if (! $mhs) {
                                    continue;
                                }

                                $statusLulus = StatusMahasiswa::updateOrCreate(
                                    ['id_enrollment_mahasiswa_angkatan_kelas' => $enrollment->id],
                                    ['status' => 'Lulus']
                                );

                                $mhs->tanggal_kelulusan = $graduationDate;
                                $mhs->id_status_terkini = $statusLulus->id;
                                $mhs->save();

                                $riwayatExists = DB::table('riwayat_status_mahasiswa')
                                    ->where('id_mahasiswa', $mhs->id)
                                    ->where('id_status', $statusLulus->id)
                                    ->where('id_tahun_akademik', $sourceTa->id)
                                    ->exists();

                                if (! $riwayatExists) {
                                    DB::table('riwayat_status_mahasiswa')->insert([
                                        'id_mahasiswa' => $mhs->id,
                                        'id_status' => $statusLulus->id,
                                        'id_tahun_akademik' => $sourceTa->id,
                                        'keterangan' => "Lulus otomatis saat kenaikan tingkat ke {$targetTa->nama_tahun_akademik}",
                                        'created_at' => $now,
                                        'updated_at' => $now,
                                    ]);
                                }

                                $graduatedCount++;
                            }
                        } else {
                            $graduatedCount = $graduatingEnrollments->count();
                        }

                        $summary['mahasiswa_diluluskan'] += $graduatedCount;
                        $summary['kelas_diluluskan'][] = [
                            'source_angkatan_kelas_id' => $sourceAk->id,
                            'angkatan' => $angkatan->angkatan,
                            'kelas' => $sourceKelas->kelas,
                            'semester_akhir' => $maxSemester,
                            'tanggal_kelulusan' => $graduationDate,
                            'mahasiswa_diluluskan' => $graduatedCount,
                        ];
                    }

                    $summary['kelas_dilewati'][] = [
                        'source_angkatan_kelas_id' => $sourceAk->id,
                        'angkatan' => $angkatan->angkatan,
                        'kelas' => $sourceKelas->kelas,
                        'target_semester' => $targetSemester,
                        'max_semester' => $maxSemester,
                        'status_aksi' => ($targetSemester > $maxSemester && $autoLulus) ? 'diluluskan' : 'dilewati',
                        'mahasiswa_diluluskan' => $graduatedCount,
                        'alasan' => $targetSemester > $maxSemester
                            ? ($autoLulus
                                ? "Melewati batas maksimal semester kurikulum ({$maxSemester}) — mahasiswa aktif otomatis diluluskan"
                                : "Melewati batas maksimal semester kurikulum ({$maxSemester})")
                            : 'Angkatan belum masuk pada tahun akademik target',
                    ];

                    continue;
                }

                $targetKelasName = self::resolveNextKelasName(
                    (string) $sourceKelas->kelas,
                    $sourceTingkat,
                    $targetTingkat
                );

                $eligibleEnrollments = $sourceAk->enrollmentKelas->filter(function (EnrollmentKelas $enrollment): bool {
                    $mhs = $enrollment->mahasiswa;
                    if (! $mhs || $mhs->tanggal_kelulusan !== null) {
                        return false;
                    }

                    $statusText = strtolower(trim((string) (
                        $enrollment->statusMahasiswa?->status
                        ?? $mhs->statusTerkini?->status
                        ?? 'Aktif'
                    )));

                    return ! in_array($statusText, self::TERMINAL_STATUSES, true);
                });

                $skippedStudentCount = $sourceAk->enrollmentKelas->count() - $eligibleEnrollments->count();

                $coursesToEnroll = collect();
                if ($enrollMataKuliah && $effectiveKurikulumId !== null) {
                    $coursesToEnroll = MataKuliah::query()
                        ->where('id_kurikulum', $effectiveKurikulumId)
                        ->where(function ($q) use ($targetSemester) {
                            $q->where('semester', $targetSemester)
                                ->orWhereHas('semesterKurikulum', fn ($sq) => $sq->where('nomor_semester', $targetSemester));
                        })
                        ->orderBy('kode_mata_kuliah')
                        ->get();
                }

                $targetAkId = null;
                $promotedStudentCount = 0;
                $enrolledCourseCount = 0;
                $isNewClass = false;

                if (! $dryRun) {
                    $targetKelas = Kelas::firstOrCreate(['kelas' => $targetKelasName]);

                    $targetAk = AngkatanKelas::firstOrCreate(
                        [
                            'kelas_id' => $targetKelas->id,
                            'angkatan_id' => $sourceAk->angkatan_id,
                            'prodi_id' => $sourceAk->prodi_id,
                            'tahun_akademik_id' => $targetTa->id,
                        ],
                        [
                            'id_kurikulum' => $effectiveKurikulumId,
                        ]
                    );

                    if ($targetAk->id_kurikulum === null && $effectiveKurikulumId !== null) {
                        $targetAk->update(['id_kurikulum' => $effectiveKurikulumId]);
                    }

                    $isNewClass = $targetAk->wasRecentlyCreated;
                    $targetAkId = $targetAk->id;

                    foreach ($eligibleEnrollments as $enrollment) {
                        $newEnrollment = EnrollmentKelas::firstOrCreate(
                            [
                                'id_mahasiswa' => $enrollment->id_mahasiswa,
                                'angkatan_kelas_id' => $targetAk->id,
                            ],
                            [
                                'prodi_id' => $enrollment->prodi_id ?? $sourceAk->prodi_id,
                            ]
                        );

                        if ($newEnrollment->wasRecentlyCreated) {
                            $promotedStudentCount++;
                        }
                    }

                    foreach ($coursesToEnroll as $mk) {
                        $emk = EnrollmentMataKuliah::firstOrCreate([
                            'tahun_akademik_id' => $targetTa->id,
                            'mata_kuliah_id' => $mk->id,
                        ]);

                        $mkAk = MataKuliahAngkatanKelas::firstOrCreate(
                            [
                                'enrollment_mata_kuliah_id' => $emk->id,
                                'angkatan_kelas_id' => $targetAk->id,
                            ],
                            [
                                'dosen_id' => null,
                            ]
                        );

                        if ($mkAk->wasRecentlyCreated) {
                            $enrolledCourseCount++;
                        }
                    }
                } else {
                    $isNewClass = true;
                    $promotedStudentCount = $eligibleEnrollments->count();
                    $enrolledCourseCount = $coursesToEnroll->count();
                }

                $summary['kelas_diproses']++;
                if ($isNewClass) {
                    $summary['kelas_dibuat']++;
                }
                $summary['mahasiswa_dipromosikan'] += $promotedStudentCount;
                $summary['mahasiswa_dilewati'] += $skippedStudentCount;
                $summary['mata_kuliah_ditawarkan'] += $enrolledCourseCount;

                $summary['detail'][] = [
                    'source_angkatan_kelas_id' => $sourceAk->id,
                    'target_angkatan_kelas_id' => $targetAkId,
                    'angkatan' => $angkatan->angkatan,
                    'id_kurikulum' => $effectiveKurikulumId,
                    'nama_kurikulum' => $kurikulum?->nama_kurikulum,
                    'kelas_asal' => $sourceKelas->kelas,
                    'kelas_tujuan' => $targetKelasName,
                    'semester_asal' => $sourceSemester,
                    'semester_tujuan' => $targetSemester,
                    'tingkat_asal' => $sourceTingkat,
                    'tingkat_tujuan' => $targetTingkat,
                    'mahasiswa_dipromosikan' => $promotedStudentCount,
                    'mahasiswa_dilewati' => $skippedStudentCount,
                    'mata_kuliah_ditawarkan' => $enrolledCourseCount,
                ];
            }
        };

        if ($dryRun) {
            $execute();
        } else {
            DB::transaction($execute);
        }

        return $summary;
    }

    /**
     * Sinkronkan (auto-enroll) seluruh mata kuliah dari kurikulum efektif angkatan/kelas
     * yang sesuai dengan semester berjalan kelas tersebut. Idempotent (tidak membuat duplikat).
     */
    public static function syncKurikulumMataKuliahForClass(AngkatanKelas $angkatanKelas): int
    {
        $angkatanKelas->loadMissing(['angkatan', 'tahunAkademik']);

        if (! $angkatanKelas->angkatan || ! $angkatanKelas->tahunAkademik) {
            return 0;
        }

        $kurikulumId = $angkatanKelas->resolveEffectiveKurikulumId();
        if ($kurikulumId === null) {
            return 0;
        }

        $semester = self::hitungSemesterAngkatan((int) $angkatanKelas->angkatan->angkatan, $angkatanKelas->tahunAkademik);
        if ($semester < 1) {
            return 0;
        }

        $courses = MataKuliah::query()
            ->where('id_kurikulum', $kurikulumId)
            ->where(function ($q) use ($semester): void {
                $q->where('semester', $semester)
                    ->orWhereHas('semesterKurikulum', fn ($sq) => $sq->where('nomor_semester', $semester));
            })
            ->get();

        $createdCount = 0;

        foreach ($courses as $mk) {
            $emk = EnrollmentMataKuliah::firstOrCreate([
                'tahun_akademik_id' => $angkatanKelas->tahun_akademik_id,
                'mata_kuliah_id' => $mk->id,
            ]);

            $mkAk = MataKuliahAngkatanKelas::firstOrCreate(
                [
                    'enrollment_mata_kuliah_id' => $emk->id,
                    'angkatan_kelas_id' => $angkatanKelas->id,
                ],
                [
                    'dosen_id' => null,
                ]
            );

            if ($mkAk->wasRecentlyCreated) {
                $createdCount++;
            }
        }

        return $createdCount;
    }
}
