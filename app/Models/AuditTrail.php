<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditTrail extends Model
{
    protected $table = 'audit_trail';

    protected $primaryKey = 'Id_audit';

    public $timestamps = false;

    protected $fillable = [
        'Id_user',
        'Aktivitas',
        'Waktu',
        'Objek_terpengaruh',
    ];

    protected $casts = [
        'Waktu' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'Id_user',
            'Id_user'
        );
    }
}