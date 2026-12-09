
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            $table->string('Nomor_dokumen', 100)->nullable();
            $table->string('Jenis_dokumen', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pengadaan', function (Blueprint $table) {
            $table->dropColumn([
                'Nomor_dokumen',
                'Jenis_dokumen',
            ]);
        });
    }
};
