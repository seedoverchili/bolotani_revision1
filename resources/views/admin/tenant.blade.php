<x-layouts.dash title="Detail Pedagang — Bolo Tani Admin" role="admin" active="dashboard">
    <div class="a-bread">
        <a href="{{ route('admin.dashboard') }}">Dashboard Utama</a> › <b>Detail Pedagang</b>
    </div>
    <h1 class="a-h1">{{ $tenant->name }}</h1>

    @if (session('ok'))
        <div class="d-alert ok" role="status"><x-icon name="circle-check" :size="16" />{{ session('ok') }}</div>
    @endif
    @if ($errors->has('product'))
        <div class="d-alert bad" role="alert">{{ $errors->first('product') }}</div>
    @endif
    {{-- 1.15 — Tampilkan pesan hasil persetujuan atau penolakan produk. --}}

    <section class="d-card" style="margin-top:16px">
        <div class="ad-head">
            <span class="in">{{ $tenant->initials() }}</span>
            <div>
                <h2>Informasi Lapak</h2>
                <div class="m"><span>ID {{ $tenant->code }}</span><span>{{ $tenant->kecamatan }}</span></div>
            </div>
            <div class="rt">
                <span class="st ok">{{ $tenant->isApproved() ? 'Aktif' : 'Belum aktif' }}</span>
            </div>
        </div>
        {{-- Profil lapak ditampilkan sebagai teks. Formulir moderasi hanya tersedia untuk produk. --}}
        <dl class="ad-two">
            <div class="ad-field"><dt>Nama Pengelola</dt><dd>{{ $tenant->owner_name }}</dd></div>
            <div class="ad-field"><dt>WhatsApp</dt><dd>{{ $tenant->whatsapp }}</dd></div>
            <div class="ad-field"><dt>Email Kontak</dt><dd>{{ $tenant->email }}</dd></div>
            <div class="ad-field"><dt>Alamat</dt><dd>{{ $tenant->address }}</dd></div>
        </dl>
    </section>

    <section class="d-card" style="margin-top:18px">
        <div style="display:flex;align-items:center;justify-content:space-between">
            <h2>Produk Pedagang <span class="cnt">{{ $tenant->products->count() }} produk</span></h2>
            @if ($tenant->products->isNotEmpty())
                <div class="p-search">
                    <x-icon name="search" :size="12" />
                    <input type="search" aria-label="Cari produk pedagang" placeholder="Cari produk pedagang..." data-filter-input>
                </div>
            @endif
        </div>

        @if ($tenant->products->isEmpty())
            <div class="empty-p">
                <div class="ci"><x-icon name="cube" :size="46" :stroke="1.2" /></div>
                <b>Belum Ada Produk</b>
            </div>
        @else
            <div style="overflow-x:auto">
                <table class="a-table" style="margin-top:16px">
                    <thead>
                        <tr><th>PRODUK</th><th>KATEGORI</th><th>HARGA</th><th>STATUS</th><th>AKSI</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($tenant->products as $product)
                            <tr data-filter-row>
                                <td>
                                    <div class="tn">
                                        <img src="{{ $product->coverUrl() }}" alt="" width="36" height="36" style="border-radius:6px;object-fit:cover">
                                        <span><b>{{ $product->name }}</b><small>SKU: {{ $product->sku }}</small></span>
                                    </div>
                                </td>
                                <td>{{ $product->categoryLabel() }}</td>
                                <td>{{ $product->priceFormatted() }} / {{ $product->unit }}</td>
                                <td>
                                    @if ($product->isApproved())
                                        <span class="tag-ok">Disetujui</span>
                                    @else
                                        <span class="tag-ok" style="background:#fef3c7;color:#b45309">Menunggu</span>
                                    @endif
                                    {{-- 1.16 — Label menunjukkan status persetujuan produk. --}}
                                </td>
                                <td>
                                    <div class="acts" style="flex-wrap:wrap">
                                        @if ($product->status === 'pending')
                                            <form method="POST" action="{{ route('admin.tenant.product.approve', [$tenant, $product]) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="hapus-p" style="color:#166534;border-color:#bbf7d0">Terima Produk</button>
                                            </form>
                                            {{-- 1.12 — Formulir ini mengirim PATCH hanya untuk produk yang masih menunggu. --}}
                                            <form method="POST"
                                                  action="{{ route('admin.tenant.product.destroy', [$tenant, $product]) }}"
                                                  data-confirm="Produk {{ $product->name }} dan data fotonya akan dihapus permanen."
                                                  data-confirm-title="Tolak produk?"
                                                  data-confirm-ok="Ya, Tolak"
                                                  data-confirm-tone="danger">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="hapus-p">Tolak Produk</button>
                                            </form>
                                            {{-- 5.1 — Penolakan mengirim DELETE untuk produk yang masih menunggu. --}}
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                {{-- 1.11 — Admin dapat melihat nama, foto, kategori, dan harga sebelum memilih tindakan. --}}
            </div>
        @endif
    </section>
</x-layouts.dash>
