<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeminjamanItem extends Model
{
    protected $table = 'peminjaman_items';

    protected $fillable = [
        'peminjaman_id',
        'sarana_prasarana_id',
        'inventaris_gudang_id',
        'id_aset',
        'jumlah',
        'status',
    ];

    public function peminjaman()
    {
        return $this->belongsTo(Peminjaman::class);
    }

    public function saranaPrasarana()
    {
        return $this->belongsTo(SaranaPrasarana::class, 'sarana_prasarana_id');
    }

    public function inventarisGudang()
    {
        return $this->belongsTo(InventarisGudang::class, 'inventaris_gudang_id');
    }

    public function aset()
    {
        return $this->belongsTo(Aset::class, 'id_aset');
    }

    public function pengembalians()
    {
        return $this->hasMany(PengembalianPeminjaman::class, 'peminjaman_item_id');
    }

    /**
     * Hitung jumlah yang sudah dikembalikan untuk item ini.
     */
    public function getTotalDikembalikanAttribute(): int
    {
        return (int) $this->pengembalians->sum('jumlah_kembali');
    }

    /**
     * Hitung sisa yang belum dikembalikan.
     */
    public function getSisaPinjamAttribute(): int
    {
        return max(0, $this->jumlah - $this->total_dikembalikan);
    }
}
