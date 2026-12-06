<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alokasi_mak', function (Blueprint $table) {
            // Data alokasi lama otomatis menjadi versi 1.
            $table->unsignedInteger('Versi_pengajuan')
                ->default(1);

            // Hapus batas unik lama.
            $table->dropUnique(
                'alokasi_mak_pengajuan_urutan_unique'
            );

            // Urutan alokasi unik untuk setiap versi pengajuan.
            $table->unique(
                [
                    'Id_pengajuan',
                    'Versi_pengajuan',
                    'Urutan_alokasi',
                ],
                'alokasi_mak_pengajuan_versi_urutan_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('alokasi_mak', function (Blueprint $table) {
            $table->dropUnique(
                'alokasi_mak_pengajuan_versi_urutan_unique'
            );

            $table->unique(
                ['Id_pengajuan', 'Urutan_alokasi'],
                'alokasi_mak_pengajuan_urutan_unique'
            );

            $table->dropColumn('Versi_pengajuan');
        });
    }
};
