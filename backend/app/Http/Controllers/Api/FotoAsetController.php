<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FotoAset;
use App\Models\Aset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FotoAsetController extends Controller
{
    public function store(Request $request, $aset_id)
    {
        $aset = Aset::findOrFail($aset_id);
        
        $request->validate([
            'foto' => 'required|image|mimes:jpeg,png,jpg|max:2048',
            'keterangan' => 'nullable|string',
            'is_thumbnail' => 'nullable|boolean'
        ]);

        if ($request->hasFile('foto')) {
            try {
                $file = $request->file('foto');
                $path = $file->store('aset', 'public');

                if ($request->is_thumbnail) {
                    FotoAset::where('id_aset', $aset->id)->update(['is_thumbnail' => false]);
                }

                $foto = FotoAset::create([
                    'id_aset' => $aset->id,
                    'nama_file' => $file->getClientOriginalName(),
                    'path_file' => $path,
                    'keterangan' => $request->keterangan,
                    'is_thumbnail' => $request->is_thumbnail ?? false,
                    'urutan' => FotoAset::where('id_aset', $aset->id)->count() + 1
                ]);

                return response()->json($foto, 201);

            } catch (\Exception $e) {
                return response()->json([
                    'message' => 'Gagal upload foto: ' . $e->getMessage()
                ], 500);
            }
        }

        return response()->json(['message' => 'File tidak ditemukan'], 400);
    }

    public function destroy(string $id)
    {
        $foto = FotoAset::findOrFail($id);
        
        try {
            if (!filter_var($foto->path_file, FILTER_VALIDATE_URL) && Storage::disk('public')->exists($foto->path_file)) {
                Storage::disk('public')->delete($foto->path_file);
            }

            $foto->delete();
            return response()->json(['message' => 'Foto berhasil dihapus']);

        } catch (\Exception $e) {
            $foto->delete();
            return response()->json(['message' => 'Foto berhasil dihapus dari database']);
        }
    }
}
