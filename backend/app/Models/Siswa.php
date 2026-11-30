<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Siswa extends Model
{
    protected $table = 'siswas';

    protected $fillable = [
        'nis',
        'nama_lengkap',
        'kelas',
        'alamat',
        'no_hp',
        'email',
    ];

    public function peminjamans()
    {
        return $this->hasMany(Peminjaman::class, 'siswa_id');
    }
}
