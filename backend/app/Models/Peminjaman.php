<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Peminjaman extends Model
{
    protected $table = 'peminjamans';

    protected $fillable = [
        'nama_peminjam',
        'identitas_peminjam',
        'kelas',
        'no_hp',
        'alamat',
        'email',
        'guru_id',
        'siswa_id',
        'role_peminjam',
        'tanggal_pinjam',
        'tanggal_kembali_rencana',
        'tanggal_kembali_aktual',
        'keperluan',
        'status',
        // Legacy columns (kept for backward compat)
        'id_aset',
        'sarana_prasarana_id',
        'inventaris_gudang_id',
        'jumlah',
    ];

    protected $appends = [
        'total_dikembalikan',
        'sisa_pinjam',
    ];

    /**
     * Total semua unit yang sudah dikembalikan (dari semua items).
     */
    public function getTotalDikembalikanAttribute(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('total_dikembalikan');
        }
        return 0;
    }

    /**
     * Total sisa pinjam dari semua items.
     */
    public function getSisaPinjamAttribute(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('sisa_pinjam');
        }
        return max(0, (int) $this->jumlah - $this->total_dikembalikan);
    }

    public function items()
    {
        return $this->hasMany(PeminjamanItem::class, 'peminjaman_id')
            ->with(['saranaPrasarana.folder', 'inventarisGudang.folder', 'aset.ruangan', 'pengembalians']);
    }

    public function pengembalians()
    {
        return $this->hasMany(PengembalianPeminjaman::class, 'peminjaman_id')
            ->with('user:id,nama_lengkap,role')
            ->orderBy('tanggal_kembali', 'desc')
            ->orderBy('id', 'desc');
    }

    public function aset()
    {
        return $this->belongsTo(Aset::class, 'id_aset');
    }

    public function saranaPrasarana()
    {
        return $this->belongsTo(SaranaPrasarana::class, 'sarana_prasarana_id');
    }

    public function inventarisGudang()
    {
        return $this->belongsTo(InventarisGudang::class, 'inventaris_gudang_id');
    }

    public function guru()
    {
        return $this->belongsTo(Guru::class, 'guru_id');
    }

    public function siswa()
    {
        return $this->belongsTo(Siswa::class, 'siswa_id');
    }
}
