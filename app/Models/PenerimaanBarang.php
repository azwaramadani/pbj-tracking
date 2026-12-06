<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PenerimaanBarang extends Model
{
    protected $table = 'penerimaan_barang';

    protected $primaryKey = 'Id_penerimaan';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = false;

    protected $fillable = [
        'Id_pengadaan',
        'Id_user_perlengkapan',
        'Status_terima',
        'Bukti_terima',
        'Tanggal_terima',
    ];

    protected $casts = [
        'Tanggal_terima' => 'date',
    ];

    public function pengadaan(): BelongsTo
    {
        return $this->belongsTo(
            Pengadaan::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user_perlengkapan',
            'Id_user'
        );
    }
}
