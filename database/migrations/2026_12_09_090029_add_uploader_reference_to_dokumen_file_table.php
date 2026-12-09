
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumen_file', function (Blueprint $table) {
            $table->unsignedBigInteger('Id_user_uploader')
                ->nullable();

            $table->foreign('Id_user_uploader')
                ->references('Id_user')
                ->on('users');
        });
    }

    public function down(): void
    {
        Schema::table('dokumen_file', function (Blueprint $table) {
            $table->dropForeign(['Id_user_uploader']);
            $table->dropColumn('Id_user_uploader');
        });
    }
};
    