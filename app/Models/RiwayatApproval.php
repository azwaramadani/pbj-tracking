<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatApproval extends Model
{
    protected $table = 'riwayat_approval';

    protected $primaryKey = 'Id_approval';

    protected $keyType = 'int';

    public $incrementing = true;

    public $timestamps = false;

    protected $fillable = [
        'Id_pengadaan',
        'Id_pengajuan',
        'Id_user_approver',
        'Id_user_uploader',
        'Tahapan_approval',
        'Tanggal_approval',
        'Catatan',
        'Status_approval',
        'Versi_pengajuan',
        'Versi_pengadaan',
    ];

    protected $casts = [
        'Tanggal_approval' => 'date',
        'Versi_pengajuan' => 'integer',
        'Versi_pengadaan' => 'integer',
    ];

    /**
     * Relasi ke pengadaan.
     */
    public function pengadaan(): BelongsTo
    {
        return $this->belongsTo(
            Pengadaan::class,
            'Id_pengadaan',
            'Id_pengadaan'
        );
    }

    /**
     * Relasi ke pengajuan surat.
     */
    public function pengajuanSurat(): BelongsTo
    {
        return $this->belongsTo(
            PengajuanSurat::class,
            'Id_pengajuan',
            'Id_pengajuan'
        );
    }

    /**
     * User yang memberikan persetujuan.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user_approver',
            'Id_user'
        );
    }

    /**
     * User yang mengunggah dokumen.
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user_uploader',
            'Id_user'
        );
    }
}
