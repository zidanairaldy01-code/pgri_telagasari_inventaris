'use client';

import { useState, useEffect } from 'react';
import { createPortal } from 'react-dom';
import axios from '@/lib/axios';
import { showErrorAlert } from '@/utils/errorHandler';
import {
  Contact, Plus, Search, RefreshCw, Edit2, Trash2,
  Loader2, X, Phone, Mail, MapPin, Handshake, Users, Filter, CheckCircle2
} from 'lucide-react';

interface SiswaItem {
  id: number;
  nis: string;
  nama_lengkap: string;
  kelas: string | null;
  alamat: string | null;
  no_hp: string | null;
  email: string | null;
  peminjamans_count?: number;
  created_at?: string;
}

export default function DataSiswaPage() {
  const [siswas, setSiswas] = useState<SiswaItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [kelasFilter, setKelasFilter] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [mounted, setMounted] = useState(false);

  // Modal State
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<SiswaItem | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [formData, setFormData] = useState({
    nis: '',
    nama_lengkap: '',
    kelas: '',
    no_hp: '',
    email: '',
    alamat: '',
  });

  useEffect(() => {
    setMounted(true);
    fetchData();
  }, []);

  const fetchData = async (showRefresh = false) => {
    if (showRefresh) setRefreshing(true);
    else setLoading(true);
    try {
      const res = await axios.get('/api/siswas?paginate=false');
      setSiswas(res.data || []);
    } catch (err) {
      console.error('Failed to fetch siswa:', err);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  const openAddModal = () => {
    setEditingItem(null);
    setFormData({
      nis: '',
      nama_lengkap: '',
      kelas: '',
      no_hp: '',
      email: '',
      alamat: '',
    });
    setIsModalOpen(true);
  };

  const openEditModal = (item: SiswaItem) => {
    setEditingItem(item);
    setFormData({
      nis: item.nis,
      nama_lengkap: item.nama_lengkap,
      kelas: item.kelas || '',
      no_hp: item.no_hp || '',
      email: item.email || '',
      alamat: item.alamat || '',
    });
    setIsModalOpen(true);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!formData.nis.trim()) {
      showErrorAlert('NIS siswa wajib diisi.', 'Validasi Form');
      return;
    }
    if (!formData.nama_lengkap.trim()) {
      showErrorAlert('Nama lengkap siswa wajib diisi.', 'Validasi Form');
      return;
    }

    setSubmitting(true);
    try {
      const payload = {
        nis: formData.nis.trim(),
        nama_lengkap: formData.nama_lengkap.trim(),
        kelas: formData.kelas.trim() || null,
        no_hp: formData.no_hp.trim() || null,
        email: formData.email.trim() || null,
        alamat: formData.alamat.trim() || null,
      };

      if (editingItem) {
        await axios.put(`/api/siswas/${editingItem.id}`, payload);
      } else {
        await axios.post('/api/siswas', payload);
      }

      setIsModalOpen(false);
      fetchData(true);
    } catch (err: any) {
      console.error(err);
      showErrorAlert(err, 'Gagal Menyimpan Data Siswa');
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelete = async (id: number, nama: string) => {
    if (!confirm(`Apakah Anda yakin ingin menghapus data siswa "${nama}"?`)) return;
    try {
      await axios.delete(`/api/siswas/${id}`);
      fetchData(true);
    } catch (err) {
      console.error(err);
      showErrorAlert(err, 'Gagal Menghapus Data Siswa');
    }
  };

  // Get distinct list of classes for filter dropdown
  const uniqueClasses = Array.from(
    new Set(siswas.map(s => s.kelas).filter(Boolean))
  ).sort() as string[];

  const filtered = siswas.filter(s => {
    const q = search.toLowerCase();
    const matchSearch =
      s.nama_lengkap.toLowerCase().includes(q) ||
      s.nis.toLowerCase().includes(q) ||
      (s.kelas && s.kelas.toLowerCase().includes(q)) ||
      (s.no_hp && s.no_hp.toLowerCase().includes(q)) ||
      (s.email && s.email.toLowerCase().includes(q)) ||
      (s.alamat && s.alamat.toLowerCase().includes(q));

    const matchKelas = !kelasFilter || s.kelas === kelasFilter;
    return matchSearch && matchKelas;
  });

  const totalSiswa = siswas.length;
  const totalPinjaman = siswas.reduce((acc, curr) => acc + (curr.peminjamans_count || 0), 0);

  return (
    <div className="space-y-6 animate-fadeInUp">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 tracking-tight flex items-center">
            <div className="w-8 h-8 rounded-xl bg-linear-to-br from-indigo-500 to-purple-600 flex items-center justify-center mr-3 shadow-sm shadow-indigo-500/20 shrink-0">
              <Contact className="h-4 w-4 text-white" />
            </div>
            Data Master Siswa
          </h1>
          <p className="text-sm text-slate-400 mt-1 ml-11">
            Daftar siswa dengan NIS, kelas, dan kontak aktif untuk otomatisasi pencatatan peminjaman aset
          </p>
        </div>

        <div className="flex items-center gap-2">
          <button
            onClick={() => fetchData(true)}
            className="p-2 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-500 transition-colors"
            title="Muat Ulang"
          >
            <RefreshCw className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`} />
          </button>
          <button
            onClick={openAddModal}
            className="flex items-center px-4 py-2.5 bg-linear-to-r from-indigo-600 to-purple-600 text-white hover:from-indigo-700 hover:to-purple-700 rounded-xl font-semibold text-sm transition-all shadow-sm shadow-indigo-500/20"
          >
            <Plus className="h-4 w-4 mr-1.5" />
            Tambah Siswa
          </button>
        </div>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-linear-to-br from-indigo-600 to-purple-600 rounded-2xl p-5 text-white shadow-sm shadow-indigo-500/20">
          <div className="flex items-center space-x-2 mb-2">
            <Contact className="h-4 w-4 text-indigo-100" />
            <p className="text-xs font-semibold text-indigo-100 uppercase tracking-wider">Total Siswa Terdaftar</p>
          </div>
          <p className="text-2xl font-bold">{loading ? '...' : totalSiswa}</p>
          <p className="text-[11px] text-indigo-100/80 mt-1">Siswa tercatat dalam master database</p>
        </div>

        <div className="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs">
          <div className="flex items-center space-x-2 mb-2">
            <Users className="h-4 w-4 text-emerald-600" />
            <p className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Kelas Terdata</p>
          </div>
          <p className="text-2xl font-bold text-slate-800">{loading ? '...' : uniqueClasses.length}</p>
          <p className="text-[11px] text-slate-400 mt-1">Variasi kelas/tingkat yang terdaftar</p>
        </div>

        <div className="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-xs">
          <div className="flex items-center space-x-2 mb-2">
            <Handshake className="h-4 w-4 text-indigo-600" />
            <p className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Aktivitas Peminjaman</p>
          </div>
          <p className="text-2xl font-bold text-slate-800">{loading ? '...' : totalPinjaman}</p>
          <p className="text-[11px] text-slate-400 mt-1">Total riwayat transaksi peminjaman siswa</p>
        </div>
      </div>

      {/* Main Table Card */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        {/* Search & Filter Bar */}
        <div className="p-4 border-b border-slate-100 flex flex-col sm:flex-row gap-3 items-center justify-between">
          <div className="flex flex-col sm:flex-row gap-2.5 w-full sm:w-auto flex-1 max-w-xl">
            <div className="relative flex-1">
              <Search className="h-4 w-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                placeholder="Cari NIS, nama siswa, kelas, no HP..."
                value={search}
                onChange={e => setSearch(e.target.value)}
                className="w-full pl-9 pr-4 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition-all"
              />
            </div>
            {uniqueClasses.length > 0 && (
              <div className="sm:w-44">
                <select
                  value={kelasFilter}
                  onChange={e => setKelasFilter(e.target.value)}
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-slate-700"
                >
                  <option value="">Semua Kelas</option>
                  {uniqueClasses.map(k => (
                    <option key={k} value={k}>
                      {k}
                    </option>
                  ))}
                </select>
              </div>
            )}
          </div>
          <p className="text-xs text-slate-400 font-medium">
            Menampilkan <span className="font-semibold text-slate-700">{filtered.length}</span> dari {totalSiswa} siswa
          </p>
        </div>

        {/* Table View */}
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="bg-slate-50/75 border-b border-slate-100 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                <th className="px-4 py-3.5 w-12 text-center">No</th>
                <th className="px-4 py-3.5">NIS & Nama Siswa</th>
                <th className="px-4 py-3.5">Kelas / Jurusan</th>
                <th className="px-4 py-3.5">Kontak</th>
                <th className="px-4 py-3.5">Alamat</th>
                <th className="px-4 py-3.5 text-center">Peminjaman</th>
                <th className="px-4 py-3.5 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-50">
              {loading ? (
                Array.from({ length: 4 }).map((_, i) => (
                  <tr key={i}>
                    <td colSpan={7} className="px-4 py-4">
                      <div className="skeleton h-5 rounded-lg w-full" />
                    </td>
                  </tr>
                ))
              ) : filtered.length === 0 ? (
                <tr>
                  <td colSpan={7} className="py-16 text-center">
                    <div className="w-14 h-14 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-3">
                      <Contact className="h-7 w-7 text-slate-300" />
                    </div>
                    <p className="font-semibold text-slate-500 text-sm">Belum ada data siswa</p>
                    <p className="text-slate-400 text-xs mt-1">
                      {search || kelasFilter ? 'Tidak ada siswa yang cocok dengan filter.' : 'Klik "+ Tambah Siswa" untuk menambahkan data siswa baru.'}
                    </p>
                  </td>
                </tr>
              ) : (
                filtered.map((item, idx) => (
                  <tr key={item.id} className="hover:bg-slate-50/80 transition-colors">
                    <td className="px-4 py-3.5 text-xs text-slate-400 text-center font-medium">{idx + 1}</td>
                    <td className="px-4 py-3.5">
                      <p className="text-sm font-semibold text-slate-800">{item.nama_lengkap}</p>
                      <div className="flex items-center space-x-1 mt-0.5">
                        <span className="text-[11px] font-mono font-semibold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-100">
                          NIS: {item.nis}
                        </span>
                      </div>
                    </td>
                    <td className="px-4 py-3.5">
                      {item.kelas ? (
                        <span className="inline-block px-2.5 py-0.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700">
                          {item.kelas}
                        </span>
                      ) : (
                        <span className="text-xs text-slate-400">—</span>
                      )}
                    </td>
                    <td className="px-4 py-3.5">
                      <div className="space-y-1 text-xs">
                        {item.no_hp ? (
                          <div className="flex items-center text-slate-600">
                            <Phone className="h-3 w-3 mr-1 text-slate-400" />
                            <span>{item.no_hp}</span>
                          </div>
                        ) : (
                          <span className="text-slate-400 text-xs">No HP: —</span>
                        )}
                        {item.email && (
                          <div className="flex items-center text-slate-500">
                            <Mail className="h-3 w-3 mr-1 text-slate-400" />
                            <span>{item.email}</span>
                          </div>
                        )}
                      </div>
                    </td>
                    <td className="px-4 py-3.5 text-xs text-slate-600 max-w-xs truncate">
                      {item.alamat ? (
                        <div className="flex items-center">
                          <MapPin className="h-3 w-3 mr-1 text-slate-400 shrink-0" />
                          <span className="truncate">{item.alamat}</span>
                        </div>
                      ) : (
                        '—'
                      )}
                    </td>
                    <td className="px-4 py-3.5 text-center">
                      <span className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                        {item.peminjamans_count || 0} kali
                      </span>
                    </td>
                    <td className="px-4 py-3.5 text-right">
                      <div className="flex items-center justify-end space-x-1">
                        <button
                          onClick={() => openEditModal(item)}
                          className="p-1.5 rounded-lg text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 transition-colors"
                          title="Edit"
                        >
                          <Edit2 className="h-3.5 w-3.5" />
                        </button>
                        <button
                          onClick={() => handleDelete(item.id, item.nama_lengkap)}
                          className="p-1.5 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50 transition-colors"
                          title="Hapus"
                        >
                          <Trash2 className="h-3.5 w-3.5" />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Form Tambah/Edit */}
      {isModalOpen && mounted && createPortal(
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
          <div className="absolute inset-0 bg-black/60 backdrop-blur-xs" onClick={() => setIsModalOpen(false)} />
          <div className="relative bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden flex flex-col">
            <div className="flex items-center justify-between p-5 border-b border-slate-100">
              <div className="flex items-center space-x-2">
                <div className="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600">
                  <Contact className="h-4 w-4" />
                </div>
                <h3 className="font-bold text-slate-900 text-base">
                  {editingItem ? 'Edit Data Siswa' : 'Tambah Data Siswa'}
                </h3>
              </div>
              <button
                onClick={() => setIsModalOpen(false)}
                className="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg transition-colors"
              >
                <X className="h-5 w-5" />
              </button>
            </div>

            <form onSubmit={handleSubmit} className="p-5 space-y-4">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    NIS (Nomor Induk Siswa) <span className="text-rose-500">*</span>
                  </label>
                  <input
                    type="text"
                    placeholder="Misal: 10245"
                    value={formData.nis}
                    onChange={e => setFormData({ ...formData, nis: e.target.value })}
                    required
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Kelas / Jurusan
                  </label>
                  <input
                    type="text"
                    placeholder="Misal: XII RPL 1"
                    value={formData.kelas}
                    onChange={e => setFormData({ ...formData, kelas: e.target.value })}
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Nama Lengkap Siswa <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  placeholder="Misal: Budi Santoso"
                  value={formData.nama_lengkap}
                  onChange={e => setFormData({ ...formData, nama_lengkap: e.target.value })}
                  required
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                />
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    No. Handphone / WA
                  </label>
                  <input
                    type="text"
                    placeholder="081234567890"
                    value={formData.no_hp}
                    onChange={e => setFormData({ ...formData, no_hp: e.target.value })}
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    Email (Opsional)
                  </label>
                  <input
                    type="email"
                    placeholder="siswa@gmail.com"
                    value={formData.email}
                    onChange={e => setFormData({ ...formData, email: e.target.value })}
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Alamat Tempat Tinggal
                </label>
                <textarea
                  rows={2}
                  placeholder="Misal: Jl. Flamboyan No. 10..."
                  value={formData.alamat}
                  onChange={e => setFormData({ ...formData, alamat: e.target.value })}
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                />
              </div>

              <div className="pt-3 flex justify-end space-x-2 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => setIsModalOpen(false)}
                  className="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-xl transition-colors"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submitting}
                  className="flex items-center px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl transition-colors disabled:opacity-50"
                >
                  {submitting && <Loader2 className="animate-spin h-3.5 w-3.5 mr-1.5" />}
                  {editingItem ? 'Simpan Perubahan' : 'Tambah Siswa'}
                </button>
              </div>
            </form>
          </div>
        </div>,
        document.body
      )}
    </div>
  );
}
