<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductModerationController extends Controller
{
    public function approve(Tenant $tenant, Product $product)
    {
        $changed = $tenant->products()->whereKey($product->id)->where('status', 'pending')
            ->update(['status' => 'approved']);

        return to_route('admin.tenant.show', $tenant)->with('ok', $changed
            ? "Produk {$product->name} berhasil diterima."
            : 'Tidak ada perubahan status. Daftar produk sudah diperbarui.');
    }
    // 1.14 — Bagian 1 · Persetujuan produk — approve() mengubah pending menjadi approved.

    public function destroy(Tenant $tenant, Product $product)
    {
        $deleted = DB::transaction(function () use ($tenant, $product) {
            $current = $tenant->products()->lockForUpdate()->findOrFail($product->id);
            if ($current->status !== 'pending') {
                return false;
            }
            $paths = $current->images()->pluck('path')->unique();
            $current->delete();

            // Hapus berkas unggahan milik produk setelah transaksi database berhasil.
            DB::afterCommit(function () use ($paths) {
                foreach ($paths as $path) {
                    if (Str::startsWith($path, 'storage/products/')) {
                        Storage::disk('public')->delete(Str::after($path, 'storage/'));
                    }
                }
            });

            return true;
        });

        if (! $deleted) {
            return to_route('admin.tenant.show', $tenant)
                ->withErrors(['product' => 'Hanya pengajuan yang masih menunggu yang dapat ditolak.']);
        }

        return to_route('admin.tenant.show', $tenant)
            ->with('ok', 'Pengajuan produk ditolak dan produknya dihapus.');
    }
    // 5.3 — Bagian 5 · Hapus produk — Data foto ikut dihapus oleh foreign key ketika produk dihapus.
}
