
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumen_file', function (Blueprint $table) {
            $table->unsignedInteger('Versi_pengajuan')
                ->default(1)
                ->after('Id_pengajuan');
        });
    }

    public function down(): void
    {
        Schema::table('dokumen_file', function (Blueprint $table) {
            $table->dropColumn('Versi_pengajuan');
        });
    }
};
