<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Angkatan extends Model
{
    protected $table = 'angkatan';

    protected $fillable = [
        'angkatan',
        'id_kurikulum',
        'jumlah_pendaftar',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'angkatan' => 'integer',
            'id_kurikulum' => 'integer',
            'jumlah_pendaftar' => 'integer',
        ];
    }

    public function kurikulum(): BelongsTo
    {
        return $this->belongsTo(Kurikulum::class, 'id_kurikulum');
    }

    public function angkatanKelas(): HasMany
    {
        return $this->hasMany(AngkatanKelas::class, 'angkatan_id');
    }
}
