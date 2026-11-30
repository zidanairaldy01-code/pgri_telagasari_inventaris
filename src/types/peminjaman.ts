export interface PengembalianItem {
  id: number;
  peminjaman_id: number;
  peminjaman_item_id?: number | null;
  jumlah_kembali: number;
  tanggal_kembali: string;
  kondisi: 'Baik' | 'Rusak Ringan' | 'Rusak Berat' | 'Hilang';
  keterangan: string | null;
  id_user?: number | null;
  created_at?: string;
  user?: {
    id: number;
    nama_lengkap: string;
    role: string;
  };
}

export interface PeminjamanDetailItem {
  id: number;
  peminjaman_id: number;
  sarana_prasarana_id?: number | null;
  inventaris_gudang_id?: number | null;
  id_aset?: number | null;
  jumlah: number;
  status: 'Dipinjam' | 'Dikembalikan Sebagian' | 'Dikembalikan';
  total_dikembalikan?: number;
  sisa_pinjam?: number;
  aset?: {
    id: number;
    nama_aset: string;
    kode_aset: string | null;
    satuan: string;
    ruangan?: { nama_ruangan: string };
  };
  sarana_prasarana?: {
    id: number;
    nama_barang: string;
    kode: string | null;
    satuan: string | null;
    folder?: { nama_folder: string };
  };
  inventaris_gudang?: {
    id: number;
    nama_barang: string;
    kode: string | null;
    satuan: string | null;
    folder?: { nama_folder: string };
  };
  pengembalians?: PengembalianItem[];
}

export interface PeminjamanItem {
  id: number;
  id_aset?: number | null;
  sarana_prasarana_id?: number | null;
  inventaris_gudang_id?: number | null;
  nama_peminjam: string;
  identitas_peminjam?: string | null;
  kelas?: string | null;
  no_hp?: string | null;
  alamat?: string | null;
  email?: string | null;
  guru_id?: number | null;
  siswa_id?: number | null;
  role_peminjam: string;
  jumlah: number;
  total_dikembalikan?: number;
  sisa_pinjam?: number;
  tanggal_pinjam: string;
  tanggal_kembali_rencana: string | null;
  tanggal_kembali_aktual: string | null;
  keperluan: string | null;
  status: 'Dipinjam' | 'Dikembalikan Sebagian' | 'Dikembalikan' | 'Terlambat';
  items?: PeminjamanDetailItem[];
  guru?: {
    id: number;
    nip: string | null;
    nama_lengkap: string;
    no_hp: string | null;
    alamat: string | null;
    email: string | null;
  };
  siswa?: {
    id: number;
    nis: string;
    nama_lengkap: string;
    kelas: string | null;
    no_hp: string | null;
    alamat: string | null;
    email: string | null;
  };
  aset?: {
    id: number;
    nama_aset: string;
    kode_aset: string | null;
    satuan: string;
    ruangan?: { nama_ruangan: string };
  };
  sarana_prasarana?: {
    id: number;
    nama_barang: string;
    kode: string | null;
    satuan: string | null;
    folder?: { nama_folder: string };
  };
  inventaris_gudang?: {
    id: number;
    nama_barang: string;
    kode: string | null;
    satuan: string | null;
    folder?: { nama_folder: string };
  };
  pengembalians?: PengembalianItem[];
}
