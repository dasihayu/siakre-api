<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Models\EnrollmentKelas;
use App\Models\MataKuliahAngkatanKelas;
use App\Models\NilaiMahasiswa;
use App\Models\User;
use App\Services\TridharmaService;
use Illuminate\Http\Request;

class DosenController extends Controller
{
    public function __construct(
        protected TridharmaService $tridharmaService
    ) {}

    /**
     * Mengambil daftar dosen dari API Tridharma.
     */
    public function index(Request $request)
    {
        $token = $request->bearerToken();
        $params = $request->only(['search', 'status', 'per_page', 'page']);

        $result = $this->tridharmaService->getDosen($token, $params);

        if (! empty($result['success']) && isset($result['data'])) {
            return response()->json($result, 200);
        }

        if (isset($result['message']) && ! empty($result['code']) && $result['code'] == 401) {
            return ApiResponse::error($result['message'], 401);
        }

        return ApiResponse::success($result['data'] ?? $result, 'Daftar dosen berhasil diambil');
    }

    /**
     * Mengambil daftar mata kuliah dan kelas yang diampu oleh Dosen tertentu.
     */
    public function mataKuliah(Request $request, string $id)
    {
        $dosenId = (int) $id;
        $dosenUser = User::find($dosenId);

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
        ])
            ->where(function ($q) use ($dosenId) {
                $q->where('dosen_id', $dosenId)
                    ->orWhere(function ($fallback) use ($dosenId) {
                        $fallback->whereNull('dosen_id')
                            ->whereHas('enrollmentMataKuliah', fn ($emk) => $emk->where('dosen_id', $dosenId));
                    });
            });

        if ($request->filled('tahun_akademik_id')) {
            $taId = (int) $request->query('tahun_akademik_id');
            $query->whereHas('angkatanKelas', fn ($q) => $q->where('tahun_akademik_id', $taId));
        }

        $list = $query->get()->map(function ($item) use ($dosenUser) {
            $matkul = $item->enrollmentMataKuliah?->mataKuliah;
            $emk = $item->enrollmentMataKuliah;
            $ak = $item->angkatanKelas;
            $dosen = $item->dosen ?? $emk?->dosen ?? $dosenUser;

            $mhsCount = EnrollmentKelas::where('angkatan_kelas_id', $item->angkatan_kelas_id)->count();
            $nilaiCount = NilaiMahasiswa::where('mata_kuliah_angkatan_kelas_id', $item->id)->count();

            return [
                'mata_kuliah_angkatan_kelas_id' => $item->id,
                'enrollment_mata_kuliah_id' => $item->enrollment_mata_kuliah_id,
                'angkatan_kelas_id' => $item->angkatan_kelas_id,
                'mata_kuliah_id' => $matkul?->id,
                'id_kurikulum' => $matkul?->id_kurikulum,
                'nama_kurikulum' => $matkul?->kurikulum?->nama_kurikulum,
                'semester_kurikulum' => $matkul?->semester,
                'kode_mata_kuliah' => $matkul?->kode_mata_kuliah,
                'nama_mata_kuliah' => $matkul?->nama_mata_kuliah,
                'sks' => $matkul?->sks,
                'kelas_id' => $ak?->kelas_id,
                'nama_kelas' => $ak?->kelas?->kelas,
                'angkatan' => $ak?->angkatan?->angkatan,
                'prodi' => $ak?->prodi?->nama_prodi,
                'tahun_akademik_id' => $ak?->tahun_akademik_id ?? $emk?->tahun_akademik_id,
                'tahun_akademik' => $ak?->tahunAkademik?->tahun ?? $emk?->tahunAkademik?->tahun,
                'semester' => $ak?->tahunAkademik?->semester ?? $emk?->tahunAkademik?->semester,
                'dosen_id' => $item->dosen_id ?? $emk?->dosen_id,
                'nama_dosen' => $dosen?->name ?? $dosen?->nama,
                'jumlah_mahasiswa' => $mhsCount,
                'jumlah_nilai_terisi' => $nilaiCount,
            ];
        });

        return ApiResponse::success($list, 'Berhasil mengambil daftar mata kuliah dan kelas dosen pengampu');
    }

    /**
     * Mengambil daftar mata kuliah dan kelas yang diampu oleh Dosen yang sedang login.
     */
    public function myMataKuliah(Request $request)
    {
        $user = auth('api')->user();
        if (! $user) {
            return ApiResponse::error('Unauthorized', 401);
        }

        return $this->mataKuliah($request, (string) $user->id);
    }
}
