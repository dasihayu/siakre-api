<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AngkatanKelas extends Model
{
    use HasFactory;

    protected $table = 'angkatan_kelas';

    protected $fillable = [
        'kelas_id',
        'angkatan_id',
        'prodi_id',
        'tahun_akademik_id',
        'id_kurikulum',
    ];

    protected $appends = [
        'effective_kurikulum_id',
    ];

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id');
    }

    public function angkatan(): BelongsTo
    {
        return $this->belongsTo(Angkatan::class, 'angkatan_id');
    }

    public function prodi(): BelongsTo
    {
        return $this->belongsTo(Prodi::class, 'prodi_id');
    }

    public function tahunAkademik(): BelongsTo
    {
        return $this->belongsTo(TahunAkademik::class, 'tahun_akademik_id');
    }

    public function kurikulum(): BelongsTo
    {
        return $this->belongsTo(Kurikulum::class, 'id_kurikulum');
    }

    public function getEffectiveKurikulumIdAttribute(): ?int
    {
        if ($this->id_kurikulum !== null) {
            return (int) $this->id_kurikulum;
        }

        if ($this->relationLoaded('angkatan') && $this->angkatan?->id_kurikulum !== null) {
            return (int) $this->angkatan->id_kurikulum;
        }

        return null;
    }

    public function resolveEffectiveKurikulumId(): ?int
    {
        if ($this->id_kurikulum !== null) {
            return (int) $this->id_kurikulum;
        }

        $this->loadMissing('angkatan');

        return $this->angkatan?->id_kurikulum !== null
            ? (int) $this->angkatan->id_kurikulum
            : null;
    }

    public function enrollmentKelas(): HasMany
    {
        return $this->hasMany(EnrollmentKelas::class, 'angkatan_kelas_id');
    }

    public function mataKuliahAngkatanKelas(): HasMany
    {
        return $this->hasMany(MataKuliahAngkatanKelas::class, 'angkatan_kelas_id');
    }

    public function mahasiswa(): BelongsToMany
    {
        return $this->belongsToMany(
            Mahasiswa::class,
            'enrollment_mahasiswa_angkatan_kelas',
            'angkatan_kelas_id',
            'id_mahasiswa'
        )->withPivot('id', 'prodi_id')->withTimestamps();
    }
}
