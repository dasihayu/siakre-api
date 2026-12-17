<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MataKuliah extends Model
{
    use HasFactory;

    protected $table = 'mata_kuliah';

    protected $fillable = [
        'id_kurikulum',
        'semester_kurikulum_id',
        'kode_mata_kuliah',
        'nama_mata_kuliah',
        'sks',
        'semester',
        'jenis',
        'sks_teori',
        'sks_praktik',
    ];

    public function kurikulum(): BelongsTo
    {
        return $this->belongsTo(Kurikulum::class, 'id_kurikulum');
    }

    public function semesterKurikulum(): BelongsTo
    {
        return $this->belongsTo(SemesterKurikulum::class, 'semester_kurikulum_id');
    }

    public function cpl(): BelongsToMany
    {
        return $this->belongsToMany(Cpl::class, 'mata_kuliah_cpl', 'id_mata_kuliah', 'id_cpl')
            ->withPivot('bobot')
            ->withTimestamps();
    }

    public function rps(): HasMany
    {
        return $this->hasMany(Rps::class, 'id_mata_kuliah');
    }
}
