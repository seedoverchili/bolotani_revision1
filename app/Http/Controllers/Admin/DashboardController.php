<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
// 3.1 — Bagian 3 · Dashboard — Hubungkan dashboard dengan model. Fungsi: Menghubungkan dashboard dengan data lapak dan produk.

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $today = now('Asia/Jakarta')->locale('id');
        $months = collect(range(5, 0))->map(function (int $ago) use ($today) {
            $month = $today->copy()->startOfMonth()->subMonths($ago);
            $end = $month->copy()->endOfMonth()->utc();
            $registered = Tenant::where('created_at', '<=', $end);

            return [
                'label' => $month->translatedFormat('M y'),
                'registered' => (clone $registered)->count(),
                'approved' => $registered->where('status', 'approved')
                    ->where(fn ($q) => $q->whereNull('approved_at')->orWhere('approved_at', '<=', $end))->count(),
            ];
        });
        // 3.6 — Bagian 3 · Dashboard — Hitung pertumbuhan lapak bulanan. Fungsi: Menghitung total kumulatif per akhir bulan WIB dari lapak yang masih tercatat. Data aktif lama tanpa tanggal persetujuan memakai tanggal daftar.

        $search = $request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '';
        $tenants = Tenant::withCount([
            'products',
            'products as pending_products_count' => fn ($query) => $query->where('status', 'pending'),
        ])->when($search !== '', function ($query) use ($search) {
            $term = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)
                ->orWhere('code', 'like', $term)->orWhere('kecamatan', 'like', $term));
        })->orderByDesc('pending_products_count')->latest()->orderByDesc('id')->paginate(10)->withQueryString();
        // 1.8 — Bagian 1 · Persetujuan produk — Urutkan lapak berdasarkan antrean. Fungsi: Mencari lapak di seluruh daftar sebelum membagi halaman. Lapak dengan antrean persetujuan terbanyak tampil dahulu.

        return view('admin.dashboard', [
            'tenantCount' => Tenant::count(),
            'productCount' => Product::approved()->whereHas('tenant', fn ($q) => $q->where('status', 'approved'))->count(),
            'pendingCount' => Product::where('status', 'pending')->count(),
            'months' => $months,
            'maxBar' => max(1, $months->max('registered')),
            'tenants' => $tenants,
        ]);
        // 3.7 — Bagian 3 · Dashboard — Hitung produk disetujui dan menunggu. Fungsi: Mengirim angka tayang dan angka menunggu secara terpisah.
    }

    public function show(Tenant $tenant)
    {
        return view('admin.tenant', [
            'tenant' => $tenant->load(['products' => fn ($q) => $q->with('images')->orderByRaw(
                'CASE WHEN status = ? THEN 0 ELSE 1 END', ['pending']
            )->latest()->orderByDesc('id')]),
        ]);
    }
    // 1.10 — Bagian 1 · Persetujuan produk — Muat produk dan fotonya. Fungsi: Memuat profil lapak, produk, dan foto produk untuk ditampilkan. Produk menunggu muncul di atas untuk diperiksa.

    public function destroyTenant(Tenant $tenant)
    {
        DB::transaction(function () use ($tenant) {
            $tenant = Tenant::lockForUpdate()->findOrFail($tenant->id);
            $photos = ProductImage::whereIn('product_id', $tenant->products()->select('id'))->pluck('path');
            $paths = $photos->push($tenant->avatar, $tenant->cover)->filter()->unique();

            // Foreign key ikut menghapus produk dan catatan foto. Akun pedagang dipertahankan.
            $tenant->delete();

            DB::afterCommit(function () use ($paths) {
                foreach ($paths as $path) {
                    if (Str::startsWith($path, ['storage/products/', 'storage/tenants/'])) {
                        Storage::disk('public')->delete(Str::after($path, 'storage/'));
                    }
                }
            });
        });

        return to_route('admin.dashboard')->with('ok', 'Lapak dan seluruh produknya telah dihapus.');
    }
}
