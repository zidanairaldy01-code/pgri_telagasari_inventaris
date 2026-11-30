<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('peminjamans', function (Blueprint $table) {
            $table->string('identitas_peminjam')->nullable()->after('nama_peminjam'); // NIP atau NIS
            $table->string('kelas')->nullable()->after('identitas_peminjam'); // Khusus Siswa
            $table->string('no_hp')->nullable()->after('kelas');
            $table->text('alamat')->nullable()->after('no_hp');
            $table->string('email')->nullable()->after('alamat');
            $table->foreignId('guru_id')->nullable()->after('email')->constrained('gurus')->nullOnDelete();
            $table->foreignId('siswa_id')->nullable()->after('guru_id')->constrained('siswas')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('peminjamans', function (Blueprint $table) {
            $table->dropForeign(['guru_id']);
            $table->dropForeign(['siswa_id']);
            $table->dropColumn([
                'identitas_peminjam',
                'kelas',
                'no_hp',
                'alamat',
                'email',
                'guru_id',
                'siswa_id',
            ]);
        });
    }
};
