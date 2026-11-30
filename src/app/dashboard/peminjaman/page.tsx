'use client';

import { useState, useEffect } from 'react';
import { createPortal } from 'react-dom';
import axios from '@/lib/axios';
import { showErrorAlert } from '@/utils/errorHandler';
import { 
  Handshake, Plus, Search, RefreshCw, CheckCircle2, Clock, X, 
  Trash2, Edit2, Loader2, RotateCcw, User, Package, History, AlertCircle,
  GraduationCap, Contact, Phone, Mail, MapPin, Check
} from 'lucide-react';
import { useIsMobile } from '@/hooks/useMediaQuery';
import { 
  MobileCard, 
  MobileCardHeader, 
  MobileCardRow, 
  MobileCardActions 
} from '@/components/MobileCard';
import PengembalianModal from '@/components/peminjaman/PengembalianModal';
import RiwayatPengembalianModal from '@/components/peminjaman/RiwayatPengembalianModal';
import { PeminjamanItem } from '@/types/peminjaman';

interface SaranaPrasarana {
  id: number;
  kode: string | null;
  nama_barang: string;
  satuan: string | null;
  stok_akhir: number;
  kondisi: string | null;
  folder?: { nama_folder: string };
}

interface InventarisGudangItem {
  id: number;
  kode: string | null;
  nama_barang: string;
  satuan: string | null;
  stok_akhir: number;
  folder?: { nama_folder: string };
}

interface CartItem {
  id?: number; // existing peminjaman_item_id when editing
  key: string; // 'sarana:ID' | 'gudang:ID' | 'aset:ID'
  type: 'sarana' | 'gudang' | 'aset';
  sarana_prasarana_id?: number | null;
  inventaris_gudang_id?: number | null;
  id_aset?: number | null;
  nama_barang: string;
  kode: string | null;
  satuan: string;
  stok_akhir: number;
  jumlah: number | '';
}

export default function PeminjamanPage() {
  const isMobile = useIsMobile();
  const [peminjamans, setPeminjamans] = useState<PeminjamanItem[]>([]);
  const [saranas, setSaranas] = useState<SaranaPrasarana[]>([]);
  const [gudangs, setGudangs] = useState<InventarisGudangItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [mounted, setMounted] = useState(false);

  // Modal Peminjaman Baru / Edit
  const [isModalOpen, setIsModalOpen] = useState(false);
  const [editingItem, setEditingItem] = useState<PeminjamanItem | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [formData, setFormData] = useState({
    selected_barang: '', // 'sarana:ID' atau 'gudang:ID'
    sarana_prasarana_id: '',
    inventaris_gudang_id: '',
    nama_peminjam: '',
    role_peminjam: 'Guru',
    identitas_peminjam: '',
    kelas: '',
    no_hp: '',
    email: '',
    alamat: '',
    guru_id: null as number | null,
    siswa_id: null as number | null,
    simpan_ke_master: false,
    jumlah: '1',
    tanggal_pinjam: new Date().toISOString().split('T')[0],
    tanggal_kembali_rencana: '',
    keperluan: '',
    status: 'Dipinjam',
  });

  // States pencarian barang & keranjang multi-barang
  const [cartItems, setCartItems] = useState<CartItem[]>([]);
  const [searchBarangQuery, setSearchBarangQuery] = useState('');
  const [showBarangSuggestions, setShowBarangSuggestions] = useState(false);

  // Autocomplete states
  const [searchBorrowerQuery, setSearchBorrowerQuery] = useState('');
  const [borrowerSuggestions, setBorrowerSuggestions] = useState<any[]>([]);
  const [loadingSuggestions, setLoadingSuggestions] = useState(false);
  const [showSuggestions, setShowSuggestions] = useState(false);
  const [borrowerFoundStatus, setBorrowerFoundStatus] = useState<string | null>(null);

  // Modal Pengembalian & Riwayat
  const [returnModalItem, setReturnModalItem] = useState<PeminjamanItem | null>(null);
  const [historyModalItem, setHistoryModalItem] = useState<PeminjamanItem | null>(null);

  useEffect(() => {
    setMounted(true);
    fetchData();
  }, []);

  // Debounced search for borrower
  useEffect(() => {
    if (!isModalOpen) return;
    if (formData.role_peminjam !== 'Guru' && formData.role_peminjam !== 'Siswa') {
      setBorrowerSuggestions([]);
      return;
    }

    const timer = setTimeout(async () => {
      if (searchBorrowerQuery.trim().length === 0) {
        setBorrowerSuggestions([]);
        return;
      }
      setLoadingSuggestions(true);
      try {
        const endpoint = formData.role_peminjam === 'Guru' ? '/api/gurus/search' : '/api/siswas/search';
        const res = await axios.get(`${endpoint}?q=${encodeURIComponent(searchBorrowerQuery)}`);
        setBorrowerSuggestions(res.data || []);
        setShowSuggestions(true);
      } catch (err) {
        console.error('Error searching borrower:', err);
      } finally {
        setLoadingSuggestions(false);
      }
    }, 250);

    return () => clearTimeout(timer);
  }, [searchBorrowerQuery, formData.role_peminjam, isModalOpen]);

  const handleSelectBorrower = (item: any) => {
    if (formData.role_peminjam === 'Guru') {
      setFormData(prev => ({
        ...prev,
        nama_peminjam: item.nama_lengkap,
        identitas_peminjam: item.nip || '',
        no_hp: item.no_hp || '',
        email: item.email || '',
        alamat: item.alamat || '',
        guru_id: item.id,
        siswa_id: null,
        simpan_ke_master: false,
      }));
      setBorrowerFoundStatus(`Terhubung ke Data Guru: ${item.nama_lengkap} (NIP: ${item.nip || '—'})`);
    } else {
      setFormData(prev => ({
        ...prev,
        nama_peminjam: item.nama_lengkap,
        identitas_peminjam: item.nis || '',
        kelas: item.kelas || '',
        no_hp: item.no_hp || '',
        email: item.email || '',
        alamat: item.alamat || '',
        siswa_id: item.id,
        guru_id: null,
        simpan_ke_master: false,
      }));
      setBorrowerFoundStatus(`Terhubung ke Data Siswa: ${item.nama_lengkap} (NIS: ${item.nis}, Kelas: ${item.kelas || '—'})`);
    }
    setShowSuggestions(false);
    setSearchBorrowerQuery('');
  };

  const handleRoleChange = (newRole: string) => {
    setFormData(prev => ({
      ...prev,
      role_peminjam: newRole,
      nama_peminjam: '',
      identitas_peminjam: '',
      kelas: '',
      no_hp: '',
      email: '',
      alamat: '',
      guru_id: null,
      siswa_id: null,
      simpan_ke_master: false,
    }));
    setSearchBorrowerQuery('');
    setBorrowerSuggestions([]);
    setShowSuggestions(false);
    setBorrowerFoundStatus(null);
  };

  const fetchData = async (showRefresh = false) => {
    if (showRefresh) setRefreshing(true); else setLoading(true);
    try {
      const [peminjamanRes, saranaRes, gudangRes] = await Promise.all([
        axios.get('/api/peminjamans'),
        axios.get('/api/sarana-prasaranas'),
        axios.get('/api/inventaris-gudang'),
      ]);
      setPeminjamans(peminjamanRes.data || []);
      setSaranas(saranaRes.data?.data || saranaRes.data || []);
      setGudangs(gudangRes.data?.data || gudangRes.data || []);
    } catch (err) {
      console.error('Failed to fetch peminjaman data:', err);
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  };

  const openAddModal = () => {
    setEditingItem(null);
    setCartItems([]);
    setFormData({
      selected_barang: '',
      sarana_prasarana_id: '',
      inventaris_gudang_id: '',
      nama_peminjam: '',
      role_peminjam: 'Guru',
      identitas_peminjam: '',
      kelas: '',
      no_hp: '',
      email: '',
      alamat: '',
      guru_id: null,
      siswa_id: null,
      simpan_ke_master: false,
      jumlah: '1',
      tanggal_pinjam: new Date().toISOString().split('T')[0],
      tanggal_kembali_rencana: '',
      keperluan: '',
      status: 'Dipinjam',
    });
    setSearchBorrowerQuery('');
    setBorrowerSuggestions([]);
    setShowSuggestions(false);
    setBorrowerFoundStatus(null);
    setSearchBarangQuery('');
    setShowBarangSuggestions(false);
    setIsModalOpen(true);
  };

  const openEditModal = (item: PeminjamanItem) => {
    setEditingItem(item);

    const mappedCart: CartItem[] = (item.items && item.items.length > 0)
      ? item.items.map(it => {
          const isSarana = !!it.sarana_prasarana_id;
          const isGudang = !!it.inventaris_gudang_id;
          const type: 'sarana' | 'gudang' | 'aset' = isSarana ? 'sarana' : isGudang ? 'gudang' : 'aset';
          const refId = it.sarana_prasarana_id || it.inventaris_gudang_id || it.id_aset || 0;
          const masterSarana = isSarana ? saranas.find(s => s.id === it.sarana_prasarana_id) : undefined;
          const masterGudang = isGudang ? gudangs.find(g => g.id === it.inventaris_gudang_id) : undefined;
          return {
            id: it.id,
            key: `${type}:${refId}`,
            type,
            sarana_prasarana_id: it.sarana_prasarana_id || null,
            inventaris_gudang_id: it.inventaris_gudang_id || null,
            id_aset: it.id_aset || null,
            nama_barang: it.sarana_prasarana?.nama_barang || it.inventaris_gudang?.nama_barang || it.aset?.nama_aset || 'Barang',
            kode: it.sarana_prasarana?.kode || it.inventaris_gudang?.kode || it.aset?.kode_aset || null,
            satuan: it.sarana_prasarana?.satuan || it.inventaris_gudang?.satuan || it.aset?.satuan || 'Unit',
            stok_akhir: masterSarana?.stok_akhir ?? masterGudang?.stok_akhir ?? 999,
            jumlah: it.jumlah,
          };
        })
      : (item.sarana_prasarana_id || item.inventaris_gudang_id || item.id_aset)
        ? [{
            key: item.sarana_prasarana_id ? `sarana:${item.sarana_prasarana_id}` : item.inventaris_gudang_id ? `gudang:${item.inventaris_gudang_id}` : `aset:${item.id_aset}`,
            type: item.sarana_prasarana_id ? 'sarana' : item.inventaris_gudang_id ? 'gudang' : 'aset',
            sarana_prasarana_id: item.sarana_prasarana_id || null,
            inventaris_gudang_id: item.inventaris_gudang_id || null,
            id_aset: item.id_aset || null,
            nama_barang: item.sarana_prasarana?.nama_barang || item.inventaris_gudang?.nama_barang || item.aset?.nama_aset || 'Barang',
            kode: item.sarana_prasarana?.kode || item.inventaris_gudang?.kode || item.aset?.kode_aset || null,
            satuan: item.sarana_prasarana?.satuan || item.inventaris_gudang?.satuan || item.aset?.satuan || 'Unit',
            stok_akhir: 999,
            jumlah: item.jumlah,
          }]
        : [];

    setCartItems(mappedCart);

    setFormData({
      selected_barang: '',
      sarana_prasarana_id: '',
      inventaris_gudang_id: '',
      nama_peminjam: item.nama_peminjam,
      role_peminjam: item.role_peminjam,
      identitas_peminjam: item.identitas_peminjam || item.guru?.nip || item.siswa?.nis || '',
      kelas: item.kelas || item.siswa?.kelas || '',
      no_hp: item.no_hp || item.guru?.no_hp || item.siswa?.no_hp || '',
      email: item.email || item.guru?.email || item.siswa?.email || '',
      alamat: item.alamat || item.guru?.alamat || item.siswa?.alamat || '',
      guru_id: item.guru_id || null,
      siswa_id: item.siswa_id || null,
      simpan_ke_master: false,
      jumlah: String(item.jumlah),
      tanggal_pinjam: item.tanggal_pinjam,
      tanggal_kembali_rencana: item.tanggal_kembali_rencana || '',
      keperluan: item.keperluan || '',
      status: item.status,
    });
    setSearchBorrowerQuery('');
    setBorrowerSuggestions([]);
    setShowSuggestions(false);
    setBorrowerFoundStatus(
      item.guru ? `Terhubung ke Data Guru: ${item.guru.nama_lengkap}` :
      item.siswa ? `Terhubung ke Data Siswa: ${item.siswa.nama_lengkap}` : null
    );
    setSearchBarangQuery('');
    setShowBarangSuggestions(false);
    setIsModalOpen(true);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (cartItems.length === 0) {
      showErrorAlert('Tambahkan minimal 1 barang yang ingin dipinjam.', 'Validasi Peminjaman');
      return;
    }
    if (!formData.nama_peminjam.trim()) {
      showErrorAlert('Nama peminjam wajib diisi.', 'Validasi Peminjaman');
      return;
    }

    setSubmitting(true);
    try {
      const payload = {
        nama_peminjam: formData.nama_peminjam.trim(),
        identitas_peminjam: formData.identitas_peminjam.trim() || null,
        kelas: formData.kelas.trim() || null,
        no_hp: formData.no_hp.trim() || null,
        email: formData.email.trim() || null,
        alamat: formData.alamat.trim() || null,
        guru_id: formData.guru_id,
        siswa_id: formData.siswa_id,
        simpan_ke_master: formData.simpan_ke_master,
        role_peminjam: formData.role_peminjam,
        tanggal_pinjam: formData.tanggal_pinjam,
        tanggal_kembali_rencana: formData.tanggal_kembali_rencana || null,
        keperluan: formData.keperluan || null,
        status: formData.status,
        items: cartItems.map(c => ({
          id: c.id,
          sarana_prasarana_id: c.sarana_prasarana_id || null,
          inventaris_gudang_id: c.inventaris_gudang_id || null,
          id_aset: c.id_aset || null,
          jumlah: Math.max(1, Number(c.jumlah) || 1),
        })),
      };

      if (editingItem) {
        await axios.put(`/api/peminjamans/${editingItem.id}`, payload);
      } else {
        await axios.post('/api/peminjamans', payload);
      }
      setIsModalOpen(false);
      fetchData(true);
    } catch (err: any) {
      console.error(err);
      showErrorAlert(err, 'Gagal Menyimpan Data Peminjaman');
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelete = async (id: number) => {
    if (!confirm('Apakah Anda yakin ingin menghapus data peminjaman ini? Seluruh riwayat pengembaliannya juga akan terhapus.')) return;
    try {
      await axios.delete(`/api/peminjamans/${id}`);
      fetchData(true);
    } catch (err) {
      console.error(err);
      showErrorAlert(err, 'Gagal Menghapus Data Peminjaman');
    }
  };

  const selectBarang = (type: 'sarana' | 'gudang', item: SaranaPrasarana | InventarisGudangItem) => {
    const key = `${type}:${item.id}`;
    setCartItems(prev => {
      const existing = prev.find(c => c.key === key);
      if (existing) {
        return prev.map(c => c.key === key ? { ...c, jumlah: (Number(c.jumlah) || 0) + 1 } : c);
      }
      return [
        ...prev,
        {
          key,
          type,
          sarana_prasarana_id: type === 'sarana' ? item.id : null,
          inventaris_gudang_id: type === 'gudang' ? item.id : null,
          id_aset: null,
          nama_barang: item.nama_barang,
          kode: item.kode || null,
          satuan: item.satuan || 'Unit',
          stok_akhir: item.stok_akhir ?? 0,
          jumlah: 1,
        },
      ];
    });
    setSearchBarangQuery('');
    setShowBarangSuggestions(false);
  };

  const updateCartQty = (key: string, qty: string) => {
    if (qty === '') {
      setCartItems(prev => prev.map(c => c.key === key ? { ...c, jumlah: '' } : c));
      return;
    }
    const parsed = parseInt(qty, 10);
    if (!isNaN(parsed)) {
      setCartItems(prev => prev.map(c => c.key === key ? { ...c, jumlah: Math.max(0, parsed) } : c));
    }
  };

  const removeCartItem = (key: string) => {
    setCartItems(prev => prev.filter(c => c.key !== key));
  };

  const filtered = peminjamans.filter(p => {
    const q = search.toLowerCase();
    const itemNames = (p.items && p.items.length > 0)
      ? p.items.map(it => it.sarana_prasarana?.nama_barang || it.inventaris_gudang?.nama_barang || it.aset?.nama_aset || '').join(' ').toLowerCase()
      : (p.sarana_prasarana?.nama_barang || p.inventaris_gudang?.nama_barang || p.aset?.nama_aset || '').toLowerCase();
    const itemKodes = (p.items && p.items.length > 0)
      ? p.items.map(it => it.sarana_prasarana?.kode || it.inventaris_gudang?.kode || it.aset?.kode_aset || '').join(' ').toLowerCase()
      : (p.sarana_prasarana?.kode || p.inventaris_gudang?.kode || p.aset?.kode_aset || '').toLowerCase();
    const identitas = (p.identitas_peminjam || p.guru?.nip || p.siswa?.nis || '').toLowerCase();
    const kelas = (p.kelas || p.siswa?.kelas || '').toLowerCase();
    const noHp = (p.no_hp || p.guru?.no_hp || p.siswa?.no_hp || '').toLowerCase();

    const matchSearch =
      p.nama_peminjam.toLowerCase().includes(q) ||
      identitas.includes(q) ||
      kelas.includes(q) ||
      noHp.includes(q) ||
      itemNames.includes(q) ||
      itemKodes.includes(q) ||
      p.role_peminjam.toLowerCase().includes(q) ||
      (p.keperluan?.toLowerCase().includes(q) ?? false);
    const matchStatus = !statusFilter || p.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalDipinjam = peminjamans.filter(p => p.status === 'Dipinjam').length;
  const totalSebagian = peminjamans.filter(p => p.status === 'Dikembalikan Sebagian').length;
  const totalDikembalikan = peminjamans.filter(p => p.status === 'Dikembalikan').length;

  const getDisplayItems = (item: PeminjamanItem) => {
    if (item.items && item.items.length > 0) {
      return item.items.map(it => {
        const nama = it.sarana_prasarana?.nama_barang || it.inventaris_gudang?.nama_barang || it.aset?.nama_aset || 'Barang Dihapus';
        const kode = it.sarana_prasarana?.kode || it.inventaris_gudang?.kode || it.aset?.kode_aset || null;
        const satuan = it.sarana_prasarana?.satuan || it.inventaris_gudang?.satuan || it.aset?.satuan || 'Unit';
        const lokasi = it.sarana_prasarana?.folder?.nama_folder
          || (it.inventaris_gudang ? (it.inventaris_gudang.folder?.nama_folder ? `Gudang (${it.inventaris_gudang.folder.nama_folder})` : 'Inventaris Gudang') : null)
          || it.aset?.ruangan?.nama_ruangan
          || 'Sarana & Prasarana';
        const isGudang = !!it.inventaris_gudang;
        const sumberLabel = isGudang ? 'Gudang' : it.sarana_prasarana ? 'Sarpras' : 'Aset';
        const kembali = it.total_dikembalikan ?? (it.pengembalians ? it.pengembalians.reduce((a, p) => a + Number(p.jumlah_kembali), 0) : 0);
        const sisa = it.sisa_pinjam ?? Math.max(0, it.jumlah - kembali);
        return { id: it.id, nama, kode, satuan, lokasi, isGudang, sumberLabel, jumlah: it.jumlah, sisa, status: it.status };
      });
    }
    const nama = item.sarana_prasarana?.nama_barang || item.inventaris_gudang?.nama_barang || item.aset?.nama_aset || 'Barang Dihapus';
    const kode = item.sarana_prasarana?.kode || item.inventaris_gudang?.kode || item.aset?.kode_aset || null;
    const satuan = item.sarana_prasarana?.satuan || item.inventaris_gudang?.satuan || item.aset?.satuan || 'Unit';
    const lokasi = item.sarana_prasarana?.folder?.nama_folder
      || (item.inventaris_gudang ? (item.inventaris_gudang.folder?.nama_folder ? `Gudang (${item.inventaris_gudang.folder.nama_folder})` : 'Inventaris Gudang') : null)
      || item.aset?.ruangan?.nama_ruangan
      || 'Sarana & Prasarana';
    const isGudang = !!item.inventaris_gudang;
    const sumberLabel = isGudang ? 'Gudang' : item.sarana_prasarana ? 'Sarpras' : 'Aset';
    const kembali = item.total_dikembalikan ?? (item.pengembalians ? item.pengembalians.reduce((a, p) => a + Number(p.jumlah_kembali), 0) : 0);
    const sisa = item.sisa_pinjam ?? Math.max(0, item.jumlah - kembali);
    return [{ id: item.id, nama, kode, satuan, lokasi, isGudang, sumberLabel, jumlah: item.jumlah, sisa, status: item.status }];
  };

  const renderStatusBadge = (status: string) => {
    switch (status) {
      case 'Dikembalikan':
        return (
          <span className="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
            <CheckCircle2 className="h-3 w-3 mr-1 text-emerald-600" />
            Dikembalikan
          </span>
        );
      case 'Dikembalikan Sebagian':
        return (
          <span className="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200">
            <RotateCcw className="h-3 w-3 mr-1 text-blue-600" />
            Kembali Sebagian
          </span>
        );
      case 'Terlambat':
        return (
          <span className="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-rose-50 text-rose-700 border border-rose-200">
            <AlertCircle className="h-3 w-3 mr-1 text-rose-600" />
            Terlambat
          </span>
        );
      case 'Dipinjam':
      default:
        return (
          <span className="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
            <Clock className="h-3 w-3 mr-1 text-amber-600" />
            Dipinjam
          </span>
        );
    }
  };

  return (
    <div className="space-y-6 animate-fadeInUp">
      {/* Page Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-slate-900 tracking-tight flex items-center">
            <div className="w-8 h-8 rounded-xl bg-linear-to-br from-indigo-500 to-purple-600 flex items-center justify-center mr-3 shadow-sm shadow-indigo-500/20 shrink-0">
              <Handshake className="h-4 w-4 text-white" />
            </div>
            Peminjaman Sarana & Prasarana
          </h1>
          <p className="text-sm text-slate-400 mt-1 ml-11">
            Pencatatan dan pemantauan peminjaman sarana prasarana dengan fitur pengembalian penuh maupun bertahap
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
            Catat Peminjaman
          </button>
        </div>
      </div>

      {/* Summary Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-linear-to-br from-indigo-600 to-purple-600 rounded-2xl p-5 text-white shadow-sm shadow-indigo-500/20">
          <div className="flex items-center space-x-2 mb-2">
            <Clock className="h-4 w-4 text-indigo-100" />
            <p className="text-xs font-semibold text-indigo-100 uppercase tracking-wider">Sedang Dipinjam</p>
          </div>
          <p className="text-3xl font-extrabold">{totalDipinjam} <span className="text-sm font-normal text-indigo-100">transaksi</span></p>
          <p className="text-xs text-indigo-100 mt-1">Belum ada pengembalian</p>
        </div>

        <div className="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
          <div className="flex items-center space-x-2 mb-2">
            <RotateCcw className="h-4 w-4 text-blue-500" />
            <p className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Kembali Sebagian</p>
          </div>
          <p className="text-3xl font-extrabold text-blue-600">{totalSebagian} <span className="text-sm font-normal text-slate-400">transaksi</span></p>
          <p className="text-xs text-slate-400 mt-1">Masih tersisa sebagian barang</p>
        </div>

        <div className="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
          <div className="flex items-center space-x-2 mb-2">
            <CheckCircle2 className="h-4 w-4 text-emerald-500" />
            <p className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Sudah Dikembalikan</p>
          </div>
          <p className="text-3xl font-extrabold text-slate-900">{totalDikembalikan} <span className="text-sm font-normal text-slate-400">transaksi</span></p>
          <p className="text-xs text-slate-400 mt-1">Lunas dan barang aman tersimpan</p>
        </div>

        <div className="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
          <div className="flex items-center space-x-2 mb-2">
            <Package className="h-4 w-4 text-slate-500" />
            <p className="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Riwayat Pinjam</p>
          </div>
          <p className="text-3xl font-extrabold text-slate-900">{peminjamans.length} <span className="text-sm font-normal text-slate-400">kali</span></p>
          <p className="text-xs text-slate-400 mt-1">Keseluruhan data peminjaman</p>
        </div>
      </div>

      {/* Main Table Card */}
      <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
        {/* Toolbar */}
        <div className="flex items-center justify-between p-4 border-b border-slate-100 gap-4 flex-wrap">
          <div className="relative flex-1 min-w-[200px] max-w-sm">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-slate-400" />
            <input
              type="text"
              placeholder="Cari peminjam, barang, keperluan..."
              value={search}
              onChange={e => setSearch(e.target.value)}
              className="w-full pl-9 pr-4 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-400 focus:bg-white transition-all"
            />
          </div>

          <div className="flex items-center space-x-3">
            <select
              value={statusFilter}
              onChange={e => setStatusFilter(e.target.value)}
              className="px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 text-slate-600 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-400 cursor-pointer"
            >
              <option value="">Semua Status</option>
              <option value="Dipinjam">Status: Dipinjam</option>
              <option value="Dikembalikan Sebagian">Status: Kembali Sebagian</option>
              <option value="Dikembalikan">Status: Dikembalikan</option>
            </select>
            <span className="text-xs text-slate-400 px-2.5 py-1 bg-slate-100 rounded-lg font-medium">
              {filtered.length} data
            </span>
          </div>
        </div>

        {/* Table / Mobile Cards */}
        {isMobile ? (
          <div className="p-3 space-y-3">
            {loading ? (
              Array.from({ length: 3 }).map((_, i) => (
                <div key={i} className="skeleton h-36 rounded-xl w-full" />
              ))
            ) : filtered.length === 0 ? (
              <div className="py-12 text-center">
                <div className="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-3">
                  <Handshake className="h-6 w-6 text-slate-300" />
                </div>
                <p className="font-semibold text-slate-500 text-sm">Belum ada catatan peminjaman</p>
                <p className="text-slate-400 text-xs mt-1">Klik &quot;+ Catat Peminjaman&quot; untuk mencatat peminjaman barang.</p>
              </div>
            ) : (
              filtered.map((item) => {
                const displayItems = getDisplayItems(item);
                const totalPinjam = displayItems.reduce((acc, d) => acc + Number(d.jumlah), 0);
                const totalKembali = item.total_dikembalikan ?? (
                  item.pengembalians ? item.pengembalians.reduce((acc, p) => acc + Number(p.jumlah_kembali), 0) : 0
                );
                const sisaPinjam = item.sisa_pinjam ?? Math.max(0, totalPinjam - totalKembali);

                return (
                  <MobileCard key={item.id} className="p-3.5 border border-slate-100 shadow-sm">
                    <MobileCardHeader
                      title={
                        <div>
                          <div className="flex items-center space-x-1.5 flex-wrap">
                            <span className="font-bold text-slate-900">{item.nama_peminjam}</span>
                            <span className="text-[10px] font-semibold px-2 py-0.5 bg-slate-100 text-slate-600 rounded">
                              {item.role_peminjam}
                            </span>
                          </div>
                          <div className="flex items-center space-x-1.5 mt-1 flex-wrap text-xs">
                            {(item.identitas_peminjam || item.guru?.nip || item.siswa?.nis) && (
                              <span className="text-[10px] font-mono font-medium px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-100">
                                {item.role_peminjam === 'Guru' ? 'NIP' : 'NIS'}: {item.identitas_peminjam || item.guru?.nip || item.siswa?.nis}
                              </span>
                            )}
                            {(item.kelas || item.siswa?.kelas) && (
                              <span className="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-100">
                                {item.kelas || item.siswa?.kelas}
                              </span>
                            )}
                            {(item.no_hp || item.guru?.no_hp || item.siswa?.no_hp) && (
                              <span className="text-[10px] text-slate-500 flex items-center">
                                <Phone className="h-2.5 w-2.5 mr-0.5 text-slate-400" />
                                {item.no_hp || item.guru?.no_hp || item.siswa?.no_hp}
                              </span>
                            )}
                          </div>
                        </div>
                      }
                      badge={renderStatusBadge(item.status)}
                    />
                    <div className="space-y-1.5 mt-2">
                      <MobileCardRow
                        label="Barang"
                        value={
                          <div className="space-y-1.5">
                            {displayItems.map((d, i) => (
                              <div key={d.id || i} className="text-right sm:text-left">
                                <span className="font-medium text-indigo-900">{d.nama}</span>{' '}
                                <span className={`text-[10px] font-semibold px-1.5 py-0.2 rounded border ${
                                  d.isGudang ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                }`}>{d.sumberLabel}</span>
                                <div className="text-xs text-slate-500">
                                  {d.jumlah} {d.satuan}
                                  {d.status === 'Dikembalikan Sebagian' && (
                                    <span className="ml-1.5 text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded font-medium border border-amber-200/60">
                                      Sisa: {d.sisa}
                                    </span>
                                  )}
                                  {d.status === 'Dikembalikan' && displayItems.length > 1 && (
                                    <span className="ml-1.5 text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded font-medium">Lunas</span>
                                  )}
                                </div>
                              </div>
                            ))}
                          </div>
                        }
                      />
                      <MobileCardRow
                        label="Keperluan"
                        value={item.keperluan || '—'}
                      />
                      <MobileCardRow
                        label="Tgl Pinjam"
                        value={<span className="font-mono text-xs">{item.tanggal_pinjam}</span>}
                      />
                      <MobileCardRow
                        label="Rencana Kembali"
                        value={<span className="font-mono text-xs">{item.tanggal_kembali_rencana || '—'}</span>}
                      />
                    </div>
                    <MobileCardActions className="pt-2 mt-2 border-t border-slate-100 flex flex-wrap gap-2">
                      {item.status !== 'Dikembalikan' && (
                        <button
                          onClick={() => setReturnModalItem(item)}
                          className="inline-flex items-center justify-center px-3 py-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-all"
                        >
                          <RotateCcw className="h-3 w-3 mr-1" />
                          Kembalikan ({sisaPinjam})
                        </button>
                      )}
                      {(item.pengembalians && item.pengembalians.length > 0) && (
                        <button
                          onClick={() => setHistoryModalItem(item)}
                          className="inline-flex items-center justify-center px-3 py-1.5 text-xs font-medium text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg transition-colors"
                        >
                          <History className="h-3 w-3 mr-1" />
                          Riwayat ({item.pengembalians.length})
                        </button>
                      )}
                      <button
                        onClick={() => openEditModal(item)}
                        className="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-medium text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors"
                      >
                        <Edit2 className="h-3.5 w-3.5 mr-1" />
                        Edit
                      </button>
                      <button
                        onClick={() => handleDelete(item.id)}
                        className="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-medium text-red-600 bg-red-50 hover:bg-red-100 transition-colors"
                      >
                        <Trash2 className="h-3.5 w-3.5 mr-1" />
                        Hapus
                      </button>
                    </MobileCardActions>
                  </MobileCard>
                );
              })
            )}
          </div>
        ) : (
          /* Table */
          <div className="overflow-x-auto">
            <table className="w-full text-left">
              <thead>
                <tr className="bg-slate-50/80 border-b border-slate-100 text-slate-400 text-[11px] uppercase tracking-widest">
                  <th className="px-4 py-3.5 font-semibold">#</th>
                  <th className="px-4 py-3.5 font-semibold">Nama Peminjam</th>
                  <th className="px-4 py-3.5 font-semibold">Barang yang Dipinjam</th>
                  <th className="px-4 py-3.5 font-semibold">Keperluan</th>
                  <th className="px-4 py-3.5 font-semibold">Tgl Pinjam</th>
                  <th className="px-4 py-3.5 font-semibold">Rencana Kembali</th>
                  <th className="px-4 py-3.5 font-semibold">Status</th>
                  <th className="px-4 py-3.5 font-semibold text-right">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-50">
                {loading ? (
                  Array.from({ length: 4 }).map((_, i) => (
                    <tr key={i}><td className="px-4 py-4" colSpan={8}><div className="skeleton h-5 rounded-lg w-full" /></td></tr>
                  ))
                ) : filtered.length === 0 ? (
                  <tr>
                    <td colSpan={8} className="py-16 text-center">
                      <div className="w-14 h-14 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto mb-3">
                        <Handshake className="h-7 w-7 text-slate-300" />
                      </div>
                      <p className="font-semibold text-slate-500 text-sm">Belum ada catatan peminjaman</p>
                      <p className="text-slate-400 text-xs mt-1">Klik &quot;+ Catat Peminjaman&quot; untuk mencatat peminjaman barang.</p>
                    </td>
                  </tr>
                ) : (
                  filtered.map((item, idx) => {
                    const displayItems = getDisplayItems(item);
                    const totalPinjam = displayItems.reduce((acc, d) => acc + Number(d.jumlah), 0);
                    const totalKembali = item.total_dikembalikan ?? (
                      item.pengembalians ? item.pengembalians.reduce((acc, p) => acc + Number(p.jumlah_kembali), 0) : 0
                    );
                    const sisaPinjam = item.sisa_pinjam ?? Math.max(0, totalPinjam - totalKembali);
                    const hasReturns = item.pengembalians && item.pengembalians.length > 0;

                    return (
                      <tr key={item.id} className="hover:bg-slate-50/80 transition-colors group">
                        <td className="px-4 py-3.5 text-xs text-slate-400 font-medium">{idx + 1}</td>
                        <td className="px-4 py-3.5">
                          <p className="text-sm font-semibold text-slate-800 flex items-center">
                            <User className="h-3.5 w-3.5 text-slate-400 mr-1.5 shrink-0" />
                            {item.nama_peminjam}
                          </p>
                          <div className="flex items-center gap-1.5 mt-1 flex-wrap">
                            <span className="text-[10px] font-semibold px-2 py-0.5 bg-slate-100 text-slate-600 rounded">
                              {item.role_peminjam}
                            </span>
                            {(item.identitas_peminjam || item.guru?.nip || item.siswa?.nis) && (
                              <span className="text-[10px] font-mono font-medium px-1.5 py-0.5 bg-indigo-50 text-indigo-700 border border-indigo-100 rounded">
                                {item.role_peminjam === 'Guru' ? 'NIP' : 'NIS'}: {item.identitas_peminjam || item.guru?.nip || item.siswa?.nis}
                              </span>
                            )}
                            {(item.kelas || item.siswa?.kelas) && (
                              <span className="text-[10px] font-medium px-1.5 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-100 rounded">
                                {item.kelas || item.siswa?.kelas}
                              </span>
                            )}
                            {(item.no_hp || item.guru?.no_hp || item.siswa?.no_hp) && (
                              <span className="text-[10px] text-slate-500 flex items-center">
                                <Phone className="h-2.5 w-2.5 mr-0.5 text-slate-400" />
                                {item.no_hp || item.guru?.no_hp || item.siswa?.no_hp}
                              </span>
                            )}
                          </div>
                        </td>
                        <td className="px-4 py-3.5">
                          <div className="space-y-1.5">
                            {displayItems.map((d, i) => (
                              <div key={d.id || i} className={i > 0 ? 'pt-1.5 border-t border-slate-100' : ''}>
                                <div className="flex items-center space-x-1.5 flex-wrap">
                                  <span className="text-sm font-semibold text-indigo-900">{d.nama}</span>
                                  <span className={`text-[10px] font-semibold px-1.5 py-0.2 rounded border ${
                                    d.isGudang
                                      ? 'bg-amber-50 text-amber-700 border-amber-200'
                                      : 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                  }`}>
                                    {d.sumberLabel}
                                  </span>
                                </div>
                                <div className="flex items-center space-x-1.5 mt-0.5 flex-wrap">
                                  <span className="text-[11px] text-slate-500 font-medium">
                                    {d.jumlah} {d.satuan}
                                  </span>
                                  {d.status === 'Dikembalikan Sebagian' && (
                                    <span className="text-[10px] font-semibold px-1.5 py-0.2 bg-amber-50 text-amber-700 border border-amber-200 rounded">
                                      Sisa: {d.sisa}
                                    </span>
                                  )}
                                  {d.status === 'Dikembalikan' && displayItems.length > 1 && (
                                    <span className="text-[10px] font-semibold px-1.5 py-0.2 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded">
                                      Lunas
                                    </span>
                                  )}
                                  {d.kode && <span className="text-[11px] text-slate-400 font-mono">· {d.kode}</span>}
                                  <span className="text-[11px] text-slate-400">· {d.lokasi}</span>
                                </div>
                              </div>
                            ))}
                          </div>
                        </td>
                        <td className="px-4 py-3.5 text-xs text-slate-600 max-w-xs truncate">
                          {item.keperluan || '—'}
                        </td>
                        <td className="px-4 py-3.5 text-xs text-slate-600 font-mono">{item.tanggal_pinjam}</td>
                        <td className="px-4 py-3.5 text-xs text-slate-600 font-mono">
                          {item.tanggal_kembali_rencana || '—'}
                        </td>
                        <td className="px-4 py-3.5">
                          {renderStatusBadge(item.status)}
                        </td>
                        <td className="px-4 py-3.5 text-right">
                          <div className="flex items-center justify-end space-x-1">
                            {item.status !== 'Dikembalikan' && (
                              <button
                                onClick={() => setReturnModalItem(item)}
                                className="inline-flex items-center px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg transition-all"
                                title={`Kembalikan barang (Sisa: ${sisaPinjam} Unit)`}
                              >
                                <RotateCcw className="h-3 w-3 mr-1" />
                                Kembalikan
                              </button>
                            )}
                            {hasReturns && (
                              <button
                                onClick={() => setHistoryModalItem(item)}
                                className="inline-flex items-center px-2 py-1 text-xs font-medium text-indigo-600 hover:text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-lg border border-indigo-100 transition-colors"
                                title="Lihat Riwayat Pengembalian"
                              >
                                <History className="h-3 w-3 mr-1" />
                                Riwayat
                              </button>
                            )}
                            <button
                              onClick={() => openEditModal(item)}
                              className="p-1.5 rounded-lg text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 transition-colors"
                              title="Edit"
                            >
                              <Edit2 className="h-3.5 w-3.5" />
                            </button>
                            <button
                              onClick={() => handleDelete(item.id)}
                              className="p-1.5 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50 transition-colors"
                              title="Hapus"
                            >
                              <Trash2 className="h-3.5 w-3.5" />
                            </button>
                          </div>
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Modal Form Tambah/Edit */}
      {isModalOpen && mounted && createPortal(
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
          <div className="absolute inset-0 bg-black/60 backdrop-blur-xs" onClick={() => setIsModalOpen(false)} />
          <div className="relative bg-white rounded-2xl shadow-2xl w-full max-w-xl max-h-[90vh] overflow-y-auto flex flex-col">
            <div className="sticky top-0 bg-white/95 backdrop-blur-xs z-20 flex items-center justify-between p-5 border-b border-slate-100">
              <div className="flex items-center space-x-2">
                <div className="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center text-indigo-600">
                  <Handshake className="h-4 w-4" />
                </div>
                <h3 className="font-bold text-slate-900 text-base">
                  {editingItem ? 'Edit Data Peminjaman' : 'Catat Peminjaman Sarana & Prasarana'}
                </h3>
              </div>
              <button onClick={() => setIsModalOpen(false)} className="p-1.5 text-slate-400 hover:text-slate-600 rounded-lg">
                <X className="h-5 w-5" />
              </button>
            </div>

            <form onSubmit={handleSubmit} className="p-5 space-y-4">
              {/* Pencarian Barang yang Dipinjam (Multi-Item Cart) */}
              <div className="space-y-2.5">
                <div className="flex items-center justify-between">
                  <label className="block text-xs font-semibold text-slate-700">
                    Cari &amp; Tambahkan Barang yang Dipinjam <span className="text-rose-500">*</span>
                  </label>
                  {cartItems.length > 0 && (
                    <span className="text-[11px] font-semibold px-2 py-0.5 bg-indigo-50 text-indigo-700 rounded-md border border-indigo-100">
                      {cartItems.length} barang dipilih
                    </span>
                  )}
                </div>

                {/* Input pencarian selalu tersedia agar bisa tambah beberapa barang */}
                <div className="relative">
                  <Package className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 pointer-events-none" />
                  <input
                    type="text"
                    placeholder="Ketik nama atau kode barang untuk menambah ke daftar..."
                    value={searchBarangQuery}
                    onChange={e => { setSearchBarangQuery(e.target.value); setShowBarangSuggestions(true); }}
                    onFocus={() => setShowBarangSuggestions(true)}
                    onBlur={() => setTimeout(() => setShowBarangSuggestions(false), 150)}
                    className="w-full pl-9 pr-4 py-2.5 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                    autoComplete="off"
                  />
                  {showBarangSuggestions && (() => {
                    const q = searchBarangQuery.toLowerCase();
                    const fSaranas = saranas.filter(s =>
                      s.nama_barang.toLowerCase().includes(q) || (s.kode?.toLowerCase().includes(q) ?? false)
                    );
                    const fGudangs = gudangs.filter(g =>
                      g.nama_barang.toLowerCase().includes(q) || (g.kode?.toLowerCase().includes(q) ?? false)
                    );
                    const hasResults = fSaranas.length > 0 || fGudangs.length > 0;
                    if (!hasResults && searchBarangQuery.length === 0) return null;
                    return hasResults ? (
                      <div className="absolute top-full mt-1 left-0 right-0 bg-white rounded-xl shadow-xl border border-slate-200 z-30 max-h-60 overflow-y-auto">
                        {fSaranas.length > 0 && (
                          <>
                            <div className="px-3 py-1.5 text-[10px] font-bold text-slate-400 uppercase tracking-widest bg-slate-50 border-b border-slate-100 sticky top-0 z-10">
                              📦 Sarana &amp; Prasarana
                            </div>
                            {fSaranas.map(s => {
                              const alreadyAdded = cartItems.some(c => c.key === `sarana:${s.id}`);
                              return (
                                <div
                                  key={`sarana:${s.id}`}
                                  onMouseDown={() => selectBarang('sarana', s)}
                                  className="px-3.5 py-2.5 hover:bg-indigo-50/70 cursor-pointer transition-colors border-b border-slate-50 last:border-0 flex items-center justify-between"
                                >
                                  <div>
                                    <p className="text-sm font-semibold text-slate-800">{s.nama_barang}</p>
                                    <div className="flex items-center gap-2 mt-0.5">
                                      <span className="text-[11px] text-slate-500">Stok: {s.stok_akhir ?? 0} {s.satuan || 'Unit'}</span>
                                      {s.kondisi && <span className="text-[11px] text-slate-400">· {s.kondisi}</span>}
                                      {s.kode && <span className="text-[10px] font-mono text-indigo-500">{s.kode}</span>}
                                    </div>
                                  </div>
                                  <span className="text-[11px] font-semibold text-indigo-600 shrink-0 ml-2">
                                    {alreadyAdded ? '+1 Lagi' : '+ Tambah'}
                                  </span>
                                </div>
                              );
                            })}
                          </>
                        )}
                        {fGudangs.length > 0 && (
                          <>
                            <div className="px-3 py-1.5 text-[10px] font-bold text-slate-400 uppercase tracking-widest bg-slate-50 border-b border-slate-100 sticky top-0 z-10">
                              🏭 Inventaris Gudang
                            </div>
                            {fGudangs.map(g => {
                              const alreadyAdded = cartItems.some(c => c.key === `gudang:${g.id}`);
                              return (
                                <div
                                  key={`gudang:${g.id}`}
                                  onMouseDown={() => selectBarang('gudang', g)}
                                  className="px-3.5 py-2.5 hover:bg-amber-50/70 cursor-pointer transition-colors border-b border-slate-50 last:border-0 flex items-center justify-between"
                                >
                                  <div>
                                    <p className="text-sm font-semibold text-slate-800">{g.nama_barang}</p>
                                    <div className="flex items-center gap-2 mt-0.5">
                                      <span className="text-[11px] text-slate-500">Stok: {g.stok_akhir ?? 0} {g.satuan || 'Unit'}</span>
                                      {g.kode && <span className="text-[10px] font-mono text-amber-600">{g.kode}</span>}
                                    </div>
                                  </div>
                                  <span className="text-[11px] font-semibold text-amber-600 shrink-0 ml-2">
                                    {alreadyAdded ? '+1 Lagi' : '+ Tambah'}
                                  </span>
                                </div>
                              );
                            })}
                          </>
                        )}
                      </div>
                    ) : (
                      <div className="absolute top-full mt-1 left-0 right-0 bg-white rounded-xl shadow-lg border border-slate-200 z-30 p-4 text-center">
                        <Package className="h-5 w-5 text-slate-300 mx-auto mb-1" />
                        <p className="text-xs text-slate-500">Tidak ada barang untuk &ldquo;{searchBarangQuery}&rdquo;</p>
                      </div>
                    );
                  })()}
                </div>

                {/* Daftar barang terpilih (Keranjang) */}
                {cartItems.length > 0 ? (
                  <div className="space-y-2 max-h-48 overflow-y-auto pr-0.5">
                    {cartItems.map((c, idx) => (
                      <div
                        key={c.key}
                        className="flex items-center justify-between gap-2 px-3 py-2 border border-indigo-200/80 rounded-xl bg-indigo-50/30"
                      >
                        <div className="flex-1 min-w-0">
                          <div className="flex items-center gap-1.5">
                            <span className="text-[11px] font-bold text-slate-400">{idx + 1}.</span>
                            <p className="text-xs font-semibold text-slate-800 truncate">{c.nama_barang}</p>
                          </div>
                          <div className="flex items-center gap-1.5 mt-0.5 flex-wrap pl-4">
                            <span className={`text-[10px] font-bold px-1.5 py-0.2 rounded border ${
                              c.type === 'gudang'
                                ? 'bg-amber-50 text-amber-700 border-amber-200'
                                : 'bg-indigo-50 text-indigo-700 border-indigo-200'
                            }`}>
                              {c.type === 'gudang' ? '🏭 Gudang' : '📦 Sarpras'}
                            </span>
                            <span className="text-[10px] text-slate-500">Stok: {c.stok_akhir} {c.satuan}</span>
                            {c.kode && <span className="text-[10px] font-mono text-slate-400">{c.kode}</span>}
                          </div>
                        </div>

                        <div className="flex items-center gap-1.5 shrink-0">
                          <input
                            type="number"
                            min="1"
                            required
                            value={c.jumlah}
                            onChange={e => updateCartQty(c.key, e.target.value)}
                            onBlur={() => {
                              if (c.jumlah === '' || Number(c.jumlah) < 1) {
                                updateCartQty(c.key, '1');
                              }
                            }}
                            className="w-16 px-2 py-1 text-xs font-semibold text-center border border-slate-200 rounded-lg bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            title="Jumlah dipinjam"
                          />
                          <span className="text-[11px] text-slate-500 w-9 truncate">{c.satuan}</span>
                          <button
                            type="button"
                            onClick={() => removeCartItem(c.key)}
                            className="p-1 text-slate-400 hover:text-rose-600 hover:bg-rose-50 rounded-lg transition-colors"
                            title="Hapus dari daftar"
                          >
                            <Trash2 className="h-3.5 w-3.5" />
                          </button>
                        </div>
                      </div>
                    ))}
                  </div>
                ) : (
                  <div className="px-3 py-3 border border-dashed border-slate-200 rounded-xl bg-slate-50/50 text-center">
                    <p className="text-xs text-slate-400">Belum ada barang dipilih. Cari &amp; klik barang di atas untuk menambahkan (bisa lebih dari 1 barang).</p>
                  </div>
                )}

                {saranas.length === 0 && gudangs.length === 0 && (
                  <p className="text-xs text-amber-600 mt-1">Belum ada data barang yang tersedia.</p>
                )}
              </div>

              {/* Status / Tipe Peminjam (Tab Selection) */}
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1.5">
                  Tipe / Status Peminjam
                </label>
                <div className="grid grid-cols-3 gap-2 p-1 bg-slate-100 rounded-xl">
                  <button
                    type="button"
                    onClick={() => handleRoleChange('Guru')}
                    className={`flex items-center justify-center py-2 px-3 text-xs font-semibold rounded-lg transition-all ${
                      formData.role_peminjam === 'Guru'
                        ? 'bg-white text-indigo-700 shadow-xs'
                        : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    <GraduationCap className="h-3.5 w-3.5 mr-1.5" />
                    Guru
                  </button>
                  <button
                    type="button"
                    onClick={() => handleRoleChange('Siswa')}
                    className={`flex items-center justify-center py-2 px-3 text-xs font-semibold rounded-lg transition-all ${
                      formData.role_peminjam === 'Siswa'
                        ? 'bg-white text-indigo-700 shadow-xs'
                        : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    <Contact className="h-3.5 w-3.5 mr-1.5" />
                    Siswa
                  </button>
                  <button
                    type="button"
                    onClick={() => handleRoleChange('Staf')}
                    className={`flex items-center justify-center py-2 px-3 text-xs font-semibold rounded-lg transition-all ${
                      formData.role_peminjam === 'Staf' || formData.role_peminjam === 'Eksternal'
                        ? 'bg-white text-indigo-700 shadow-xs'
                        : 'text-slate-600 hover:text-slate-900'
                    }`}
                  >
                    <User className="h-3.5 w-3.5 mr-1.5" />
                    Staf / Umum
                  </button>
                </div>
              </div>

              {/* Autocomplete / Pencarian Data Master (Khusus Guru & Siswa) */}
              {(formData.role_peminjam === 'Guru' || formData.role_peminjam === 'Siswa') && (
                <div className="relative p-3.5 bg-indigo-50/50 rounded-2xl border border-indigo-100/80 space-y-2">
                  <div className="flex items-center justify-between">
                    <label className="text-xs font-bold text-indigo-900 flex items-center">
                      <Search className="h-3.5 w-3.5 mr-1 text-indigo-600" />
                      {formData.role_peminjam === 'Guru' ? 'Cari Data Guru (NIP / Nama)' : 'Cari Data Siswa (NIS / Nama / Kelas)'}
                    </label>
                    {borrowerFoundStatus && (
                      <span className="text-[10px] text-emerald-700 bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-md flex items-center font-medium">
                        <Check className="h-3 w-3 mr-1 text-emerald-600" />
                        Terhubung
                      </span>
                    )}
                  </div>

                  <div className="relative">
                    <input
                      type="text"
                      placeholder={
                        formData.role_peminjam === 'Guru'
                          ? 'Ketik NIP atau Nama Guru untuk mencari...'
                          : 'Ketik NIS, Nama, atau Kelas siswa...'
                      }
                      value={searchBorrowerQuery}
                      onChange={e => {
                        setSearchBorrowerQuery(e.target.value);
                        if (!showSuggestions) setShowSuggestions(true);
                      }}
                      onFocus={() => {
                        if (borrowerSuggestions.length > 0) setShowSuggestions(true);
                      }}
                      className="w-full pl-9 pr-8 py-2 text-xs border border-indigo-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                    />
                    <Search className="h-3.5 w-3.5 text-indigo-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    {loadingSuggestions && (
                      <Loader2 className="h-3.5 w-3.5 text-indigo-600 animate-spin absolute right-3 top-1/2 -translate-y-1/2" />
                    )}
                  </div>

                  {/* Suggestion Dropdown */}
                  {showSuggestions && borrowerSuggestions.length > 0 && (
                    <div className="absolute left-3.5 right-3.5 top-full mt-1 bg-white rounded-xl shadow-xl border border-slate-200 z-30 max-h-56 overflow-y-auto divide-y divide-slate-100">
                      {borrowerSuggestions.map(item => (
                        <div
                          key={item.id}
                          onClick={() => handleSelectBorrower(item)}
                          className="p-2.5 hover:bg-indigo-50/70 cursor-pointer transition-colors flex items-center justify-between"
                        >
                          <div>
                            <p className="text-xs font-semibold text-slate-800">{item.nama_lengkap}</p>
                            <p className="text-[11px] text-slate-500 font-mono mt-0.5">
                              {formData.role_peminjam === 'Guru' ? (
                                item.nip ? `NIP: ${item.nip}` : 'NIP: (Belum ada)'
                              ) : (
                                `NIS: ${item.nis} ${item.kelas ? `• Kelas: ${item.kelas}` : ''}`
                              )}
                            </p>
                          </div>
                          {item.no_hp && (
                            <span className="text-[11px] text-slate-400 font-mono">{item.no_hp}</span>
                          )}
                        </div>
                      ))}
                    </div>
                  )}

                  {showSuggestions && searchBorrowerQuery && borrowerSuggestions.length === 0 && !loadingSuggestions && (
                    <div className="p-2 text-center text-xs text-slate-500 bg-white rounded-xl border border-slate-200">
                      Data tidak ditemukan di master data. Anda dapat mengisinya secara manual di form bawah.
                    </div>
                  )}

                  {borrowerFoundStatus && (
                    <p className="text-[11px] text-indigo-700 bg-indigo-100/60 p-2 rounded-lg leading-tight">
                      {borrowerFoundStatus}
                    </p>
                  )}
                </div>
              )}

              {/* Form Input Detail Identitas */}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">
                    {formData.role_peminjam === 'Guru'
                      ? 'NIP Guru'
                      : formData.role_peminjam === 'Siswa'
                      ? 'NIS Siswa'
                      : 'Nomor Identitas (Opsional)'}
                    {formData.role_peminjam === 'Siswa' && (
                      <span className="text-[11px] text-slate-400 font-normal ml-1">(opsional jika lupa)</span>
                    )}
                  </label>
                  <input
                    type="text"
                    placeholder={
                      formData.role_peminjam === 'Guru'
                        ? '19850712 201001...'
                        : formData.role_peminjam === 'Siswa'
                        ? 'Misal: 10245'
                        : 'KTP / NIK / ID'
                    }
                    value={formData.identitas_peminjam}
                    onChange={e => setFormData({ ...formData, identitas_peminjam: e.target.value })}
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>

                {formData.role_peminjam === 'Siswa' ? (
                  <div>
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      Kelas / Jurusan <span className="text-rose-500">*</span>
                    </label>
                    <input
                      type="text"
                      placeholder="Misal: XII RPL 1"
                      value={formData.kelas}
                      onChange={e => setFormData({ ...formData, kelas: e.target.value })}
                      required={formData.role_peminjam === 'Siswa' && !formData.identitas_peminjam}
                      className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                    />
                  </div>
                ) : (
                  <div>
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      No. Handphone / WhatsApp
                    </label>
                    <input
                      type="text"
                      placeholder="081234567890"
                      value={formData.no_hp}
                      onChange={e => setFormData({ ...formData, no_hp: e.target.value })}
                      className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                    />
                  </div>
                )}
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Nama Lengkap Peminjam <span className="text-rose-500">*</span>
                </label>
                <input
                  type="text"
                  placeholder={
                    formData.role_peminjam === 'Guru'
                      ? 'Misal: Dra. Hj. Nurhayati, M.Pd'
                      : formData.role_peminjam === 'Siswa'
                      ? 'Misal: Budi Santoso'
                      : 'Nama lengkap peminjam'
                  }
                  value={formData.nama_peminjam}
                  onChange={e => setFormData({ ...formData, nama_peminjam: e.target.value })}
                  required
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                />
              </div>

              {formData.role_peminjam === 'Siswa' && (
                <div className="grid grid-cols-2 gap-3">
                  <div>
                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                      No. Handphone / WA Siswa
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
              )}

              {/* Checkbox Simpan ke Master Data (Jika belum terhubung ke ID master) */}
              {((formData.role_peminjam === 'Guru' && !formData.guru_id) ||
                (formData.role_peminjam === 'Siswa' && !formData.siswa_id && formData.identitas_peminjam)) && (
                <div className="flex items-center space-x-2 pt-1">
                  <input
                    type="checkbox"
                    id="simpanMaster"
                    checked={formData.simpan_ke_master}
                    onChange={e => setFormData({ ...formData, simpan_ke_master: e.target.checked })}
                    className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                  />
                  <label htmlFor="simpanMaster" className="text-xs text-slate-700 font-medium cursor-pointer">
                    Simpan data ini secara otomatis ke {formData.role_peminjam === 'Guru' ? 'Master Data Guru' : 'Master Data Siswa'}
                  </label>
                </div>
              )}

              {/* Tanggal Pinjam & Rencana Kembali */}
              <div className="grid grid-cols-2 gap-3 pt-1">
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Tanggal Pinjam <span className="text-rose-500">*</span></label>
                  <input
                    type="date"
                    value={formData.tanggal_pinjam}
                    onChange={e => setFormData({ ...formData, tanggal_pinjam: e.target.value })}
                    required
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-slate-700 mb-1">Rencana Kembali</label>
                  <input
                    type="date"
                    value={formData.tanggal_kembali_rencana}
                    onChange={e => setFormData({ ...formData, tanggal_kembali_rencana: e.target.value })}
                    className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Keperluan / Tujuan Peminjaman</label>
                <textarea
                  rows={2}
                  placeholder="Misal: Praktik Pembelajaran di Ruang Lab / Kelas..."
                  value={formData.keperluan}
                  onChange={e => setFormData({ ...formData, keperluan: e.target.value })}
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">Status Peminjaman</label>
                <select
                  value={formData.status}
                  onChange={e => setFormData({ ...formData, status: e.target.value as any })}
                  className="w-full px-3 py-2 text-sm border border-slate-200 rounded-xl bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 focus:bg-white"
                >
                  <option value="Dipinjam">Dipinjam</option>
                  <option value="Dikembalikan Sebagian">Dikembalikan Sebagian</option>
                  <option value="Dikembalikan">Dikembalikan</option>
                </select>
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
                  {editingItem ? 'Simpan Perubahan' : 'Simpan Peminjaman'}
                </button>
              </div>
            </form>
          </div>
        </div>,
        document.body
      )}

      {/* Modal Pengembalian */}
      <PengembalianModal
        isOpen={!!returnModalItem}
        peminjaman={returnModalItem}
        onClose={() => setReturnModalItem(null)}
        onSuccess={() => fetchData(true)}
      />

      {/* Modal Riwayat Pengembalian */}
      <RiwayatPengembalianModal
        isOpen={!!historyModalItem}
        peminjaman={historyModalItem}
        onClose={() => setHistoryModalItem(null)}
        onOpenReturnModal={() => {
          if (historyModalItem) setReturnModalItem(historyModalItem);
        }}
      />
    </div>
  );
}
