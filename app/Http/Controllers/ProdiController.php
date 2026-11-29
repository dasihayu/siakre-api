<?php

namespace App\Http\Controllers;

use App\Helpers\ApiResponse;
use App\Http\Requests\Prodi\StoreProdiRequest;
use App\Http\Requests\Prodi\UpdateProdiRequest;
use App\Models\Prodi;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;

class ProdiController extends Controller
{
    /**
     * Tampil semua data program studi beserta relasi UPPS.
     */
    public function index(): JsonResponse
    {
        $data = Prodi::with('upps')->get();

        return ApiResponse::success($data, 'Berhasil mengambil data Prodi');
    }

    /**
     * Tambah data program studi baru.
     */
    public function store(StoreProdiRequest $request): JsonResponse
    {
        $prodi = Prodi::create($request->validated());

        return ApiResponse::success($prodi->load('upps'), 'Data Prodi berhasil ditambahkan', 201);
    }

    /**
     * Tampil detail satu data program studi spesifik.
     */
    public function show(string $id): JsonResponse
    {
        $prodi = Prodi::with('upps')->find($id);

        if (! $prodi) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        return ApiResponse::success($prodi, 'Berhasil mengambil detail data Prodi');
    }

    /**
     * Update data program studi.
     */
    public function update(UpdateProdiRequest $request, string $id): JsonResponse
    {
        $prodi = Prodi::find($id);

        if (! $prodi) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        $prodi->update($request->validated());

        return ApiResponse::success($prodi->load('upps'), 'Data Prodi berhasil diupdate');
    }

    /**
     * Hapus data program studi.
     */
    public function destroy(string $id): JsonResponse
    {
        $prodi = Prodi::find($id);

        if (! $prodi) {
            return ApiResponse::error('Data tidak ditemukan', 404);
        }

        try {
            $prodi->delete();

            return ApiResponse::success(null, 'Data berhasil dihapus');
        } catch (QueryException $e) {
            if ($e->getCode() == '23000') {
                return ApiResponse::error('Prodi Masih Digunakan', 400);
            }

            return ApiResponse::error('Gagal menghapus data', 500);
        }
    }
}
