# Standar arsitektur Project POS

Dokumen ini mengikuti arsitektur Next.js App Router, TypeScript, Tailwind CSS, dan PostgreSQL. Gunakan alur **page/UI → route handler → service → repository → database** untuk fitur baru.

## Struktur modul

```text
src/
├── app/
│   ├── (workspace)/[section]/page.tsx  # adapter halaman
│   └── api/<module>/route.ts           # controller HTTP
├── components/                         # komponen UI reusable
├── lib/                                # sesi, DB, response, utilitas
├── repositories/                       # query dan persistensi
└── services/                            # use case dan aturan bisnis
```

## Route handler / controller

Route handler adalah lapisan HTTP. Tugasnya membaca parameter/body, memeriksa autentikasi dan role, memanggil satu service, lalu membentuk status dan response HTTP.

```ts
export async function POST(request: NextRequest) {
  try {
    const user = await requireSession();
    const input = await request.json();
    const result = await checkoutSale(input, user);
    return NextResponse.json({ sale: result }, { status: 201 });
  } catch (error) {
    return errorResponse(error);
  }
}
```

Jangan menghitung total atau mengubah stok di komponen React maupun route handler. Validasi akses dilakukan di server pada setiap endpoint privat.

## Service

Service mewakili satu use case. Ia memvalidasi keputusan bisnis, mengatur urutan operasi, dan memakai transaksi database bila beberapa tabel harus konsisten.

```ts
export async function transferStock(input: TransferStockInput, user: SessionUser) {
  if (input.fromWarehouseId === input.toWarehouseId) invalid("Gudang harus berbeda.");
  return withTransaction(async (connection) => {
    // Kunci saldo, cek stok tersedia, pindahkan kuantitas,
    // dan tulis stock_movements dalam transaksi yang sama.
  });
}
```

Gunakan integer sen untuk perhitungan uang. Baca harga dari database; jangan mempercayai total dari browser.

## Repository

Repository mengisolasi SQL dan persistensi. Ikat semua nilai sebagai parameter dan gunakan nama tabel/kolom dari allowlist.

```ts
export async function findActiveProduct(id: number, connection: PoolConnection) {
  const { rows } = await connection.query(
    "SELECT id, sku, name, sell_price FROM products WHERE id = $1 AND is_active = TRUE FOR UPDATE",
    [id],
  );
  return rows[0] ?? null;
}
```

Hindari repository generik yang membocorkan kueri bebas ke service. Gunakan parameter PostgreSQL (`$1`, `$2`, dan seterusnya), bukan interpolasi nilai request. Pisahkan query laporan yang kompleks agar tetap mudah diperiksa.

## UI ringkas dan konsisten

- Gunakan label Bahasa Indonesia yang konkret, judul halaman pendek, dan satu kalimat petunjuk.
- Prioritaskan aksi utama; simpan aksi berisiko seperti membatalkan transaksi di tombol terpisah dan minta konfirmasi.
- Tabel menampilkan informasi penting, pencarian, status, dan aksi singkat. Bungkus tabel dengan area scroll horizontal pada layar kecil.
- Form memakai label tetap, placeholder sebagai contoh, validasi dekat field, dan pesan hasil yang jelas.
- Kasir mengutamakan pencarian barcode, jumlah, harga, diskon, total, metode bayar, dan tombol checkout.
- Gunakan komponen bersama dari `src/components` dan token gaya pada `src/app/globals.css`; hindari warna/spacing acak per halaman.
- Pastikan fokus keyboard terlihat, tombol memiliki nama aksesibel, dan status tidak dibedakan dengan warna saja.

## Penambahan fitur

1. Tambahkan tipe input/output pada service.
2. Implementasikan aturan bisnis di `src/services`.
3. Tambahkan query berparameter di `src/repositories` bila dibutuhkan.
4. Buat controller route handler yang memanggil service.
5. Hubungkan form/UI melalui API dan tampilkan state kosong, loading, error, serta sukses.
6. Perbarui README dan `PROJECT_FLOW.md` jika alur/status bertambah.
