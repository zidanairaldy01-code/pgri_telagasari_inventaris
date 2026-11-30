<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Guru extends Model
{
    protected $table = 'gurus';

    protected $fillable = [
        'nip',
        'nama_lengkap',
        'alamat',
        'no_hp',
        'email',
    ];

    public function peminjamans()
    {
        return $this->hasMany(Peminjaman::class, 'guru_id');
    }
}
