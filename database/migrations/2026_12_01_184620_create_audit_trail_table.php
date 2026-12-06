<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_trail', function (Blueprint $table) {

            $table->bigIncrements('Id_audit');

            $table->unsignedBigInteger('Id_user');

            $table->string('Aktivitas', 200);

            $table->timestamp('Waktu')->useCurrent();

            $table->string('Objek_terpengaruh', 255)->nullable();

            // Relasi ke tabel users.
            $table->foreign('Id_user')
                ->references('Id_user')
                ->on('users')
                ->restrictOnDelete();

            // Index untuk pencarian aktivitas.
            $table->index('Id_user');
            $table->index('Waktu');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_trail');
    }
};