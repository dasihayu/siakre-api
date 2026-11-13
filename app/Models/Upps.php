<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Upps extends Model
{
    use HasFactory;

    protected $table = 'upps';

    protected $fillable = [
        'id_pt',
        'kode_upps',
        'nama_upps',
        'pimpinan_upps',
        'jenis',
    ];

    /**
     * Relasi ke Perguruan Tinggi
     */
    public function perguruanTinggi(): BelongsTo
    {
        return $this->belongsTo(PerguruanTinggi::class, 'id_pt');
    }

    /**
     * Relasi 1 UPPS menaungi banyak Program Studi via id_upps
     */
    public function prodis(): HasMany
    {
        return $this->hasMany(Prodi::class, 'id_upps');
    }

    /**
     * Relasi ke Anggota UPPS
     */
    public function anggotaUpps(): HasMany
    {
        return $this->hasMany(AnggotaUpps::class, 'id_upps');
    }
}
