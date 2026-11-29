<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mahasiswa extends Model
{
    use HasFactory;

    protected $table = 'data_mahasiswa';

    protected $fillable = [
        'nim',
        'nama_mahasiswa',
        'tahun_masuk',
        'jenis_pendaftaran',
        'tanggal_kelulusan',
        'masa_studi_bulan',
        'masa_tunggu_bulan',
        'tempat_kerja',
        'sudah_bekerja',
        'sesuai_bidang',
    ];

    protected $casts = [
        'nim' => 'integer',
        'tahun_masuk' => 'integer',
        'masa_studi_bulan' => 'integer',
        'masa_tunggu_bulan' => 'integer',
        'tanggal_kelulusan' => 'date',
        'sudah_bekerja' => 'boolean',
        'sesuai_bidang' => 'boolean',
    ];

    protected $appends = [
        'nim_display',
    ];

    public function getNimDisplayAttribute(): string
    {
        $raw = (string) $this->nim;
        if (preg_match('/^(\d)(\d{2})(\d{2})(\d)(\d{2})$/', $raw, $m)) {
            return "{$m[1]}.{$m[2]}.{$m[3]}.{$m[4]}.{$m[5]}";
        }

        return $raw;
    }

    /**
     * Scope a query to filter mahasiswa by kategori (jenis_pendaftaran).
     *
     * Nilai yang valid: baru, transfer, asing
     */
    public function scopeKategori(Builder $query, ?string $kategori): Builder
    {
        if ($kategori === null) {
            return $query;
        }

        return $query->where('jenis_pendaftaran', $kategori);
    }

    public function nilaiMahasiswa(): HasMany
    {
        return $this->hasMany(NilaiMahasiswa::class, 'mahasiswa_id');
    }

    public function prestasiMahasiswa(): HasMany
    {
        return $this->hasMany(PrestasiMahasiswa::class, 'id_mahasiswa');
    }

    public function enrollmentKelas(): HasMany
    {
        return $this->hasMany(EnrollmentKelas::class, 'id_mahasiswa');
    }
}
