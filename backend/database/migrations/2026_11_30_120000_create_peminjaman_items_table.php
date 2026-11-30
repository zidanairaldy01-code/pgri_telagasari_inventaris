<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Buat tabel peminjaman_items
        Schema::create('peminjaman_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('peminjaman_id')->constrained('peminjamans')->cascadeOnDelete();
            $table->foreignId('sarana_prasarana_id')->nullable()->constrained('sarana_prasaranas')->nullOnDelete();
            $table->foreignId('inventaris_gudang_id')->nullable()->constrained('inventaris_gudangs')->nullOnDelete();
            $table->foreignId('id_aset')->nullable()->constrained('asets')->nullOnDelete();
            $table->integer('jumlah')->default(1);
            $table->string('status')->default('Dipinjam'); // Dipinjam, Dikembalikan Sebagian, Dikembalikan
            $table->timestamps();
        });

        // 2. Migrasi data lama: satu item per peminjaman yang sudah ada
        $peminjamans = DB::table('peminjamans')->get();
        foreach ($peminjamans as $p) {
            DB::table('peminjaman_items')->insert([
                'peminjaman_id'       => $p->id,
                'sarana_prasarana_id' => $p->sarana_prasarana_id ?? null,
                'inventaris_gudang_id'=> $p->inventaris_gudang_id ?? null,
                'id_aset'             => $p->id_aset ?? null,
                'jumlah'              => $p->jumlah ?? 1,
                'status'              => $p->status ?? 'Dipinjam',
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);
        }

        // 3. Tambah peminjaman_item_id ke pengembalian_peminjamans (nullable, link ke item)
        Schema::table('pengembalian_peminjamans', function (Blueprint $table) {
            $table->foreignId('peminjaman_item_id')
                ->nullable()
                ->after('peminjaman_id')
                ->constrained('peminjaman_items')
                ->nullOnDelete();
        });

        // 4. Backfill: link existing pengembalian ke item yg baru dibuat
        // Ambil mapping peminjaman_id -> peminjaman_item_id (1-1 untuk data lama)
        $items = DB::table('peminjaman_items')->get()->keyBy('peminjaman_id');
        DB::table('pengembalian_peminjamans')->orderBy('id')->chunk(200, function ($rows) use ($items) {
            foreach ($rows as $row) {
                if (isset($items[$row->peminjaman_id])) {
                    DB::table('pengembalian_peminjamans')
                        ->where('id', $row->id)
                        ->update(['peminjaman_item_id' => $items[$row->peminjaman_id]->id]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('pengembalian_peminjamans', function (Blueprint $table) {
            $table->dropForeignIfExists(['peminjaman_item_id']);
            $table->dropColumnIfExists('peminjaman_item_id');
        });
        Schema::dropIfExists('peminjaman_items');
    }
};
