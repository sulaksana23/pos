# Daftar Rute & Payload API

Aplikasi ini berbasis halaman web (Blade) dengan beberapa endpoint JSON untuk layar kasir, pesan mandiri QR, dan layar dapur. Tidak ada API publik terpisah; semua rute memakai sesi web Laravel + CSRF (kecuali rute publik pesan mandiri yang memakai token meja).

## Daftar Isi

- [Daftar Rute](#daftar-rute)
- [Payload JSON](#payload-json)
  - [POST /kasir](#post-kasir)
  - [POST /kasir/open-bills](#post-kasiropen-bills)
  - [Gabung & pisah pesanan](#gabung--pisah-pesanan)
  - [Split payment](#split-payment)
  - [Aturan field & respons](#aturan-field--respons)
  - [Cetak thermal](#cetak-thermal)
- [Memeriksa rute](#memeriksa-rute)

Keterangan akses: **publik** = tanpa login, **guest** = hanya belum login, **auth** = admin & kasir, **admin** = khusus admin (kasir mendapat 403).

## Daftar Rute

| Method | URI | Nama | Akses |
|---|---|---|---|
| GET | `/` | `home` | publik (redirect dashboard/login) |
| GET | `/login` | `login` | guest |
| POST | `/login` | `login.store` | guest |
| GET | `/register` | `register` | guest |
| POST | `/register` | `register.store` | guest |
| POST | `/logout` | `logout` | auth |
| GET | `/dashboard` | `dashboard` | admin (kasir diarahkan ke `/kasir`) |
| GET | `/kasir` | `kasir` | auth |
| POST | `/kasir` | `kasir.store` | auth |
| POST | `/kasir/open-bills` | `kasir.open-bills.store` | auth |
| DELETE | `/kasir/open-bills/{openBill}` | `kasir.open-bills.destroy` | auth |
| POST | `/kasir/open-bills/{openBill}/move` | `kasir.open-bills.move` | auth |
| POST | `/kasir/open-bills/{openBill}/merge` | `kasir.open-bills.merge` | auth |
| POST | `/kasir/open-bills/{openBill}/split` | `kasir.open-bills.split` | auth |
| GET | `/tables` | `tables.index` | admin |
| POST | `/tables` | `tables.store` | admin |
| PUT/PATCH | `/tables/{table}` | `tables.update` | admin |
| DELETE | `/tables/{table}` | `tables.destroy` | admin |
| GET | `/tables/{table}/qr` | `tables.qr` | admin |
| GET | `/order/{token}` | `self-order.show` | publik (token QR) |
| GET | `/order/{token}/status` | `self-order.status` | publik (token QR) |
| POST | `/order/{token}` | `self-order.store` | publik (token QR) |
| POST | `/order/{token}/cancel` | `self-order.cancel` | publik (token QR) |
| POST | `/order/{token}/pay` | `self-order.pay` | publik (token QR); membuat kode QRIS |
| GET | `/reservations` | `reservations.index` | auth |
| POST | `/reservations` | `reservations.store` | auth |
| PUT/PATCH | `/reservations/{reservation}` | `reservations.update` | auth |
| POST | `/reservations/{reservation}/seat` | `reservations.seat` | auth |
| POST | `/reservations/{reservation}/complete` | `reservations.complete` | auth |
| POST | `/reservations/{reservation}/cancel` | `reservations.cancel` | auth |
| GET | `/kitchen` | `kitchen.index` | auth |
| GET | `/kitchen/feed` | `kitchen.feed` | auth |
| POST | `/kitchen/tickets/{kitchenTicket}/status` | `kitchen.status` | auth |
| GET | `/kitchen/tickets/{kitchenTicket}/print` | `kitchen.print` | auth |
| POST | `/kitchen/tickets/{kitchenTicket}/print-thermal` | `kitchen.print-thermal` | auth (printer thermal aktif) |
| GET | `/products` | `products.index` | auth |
| GET | `/products/create` | `products.create` | admin |
| POST | `/products` | `products.store` | admin |
| GET | `/products/{product}/edit` | `products.edit` | admin |
| PUT/PATCH | `/products/{product}` | `products.update` | admin |
| DELETE | `/products/{product}` | `products.destroy` | admin |
| GET | `/transactions` | `transactions.index` | auth (kasir: milik sendiri) |
| GET | `/transactions/{transaction}` | `transactions.show` | auth (kasir: milik sendiri) |
| GET | `/transactions/{transaction}/receipt` | `transactions.receipt` | auth (kasir: milik sendiri) |
| POST | `/transactions/{transaction}/void` | `transactions.void` | admin |
| POST | `/transactions/{transaction}/returns` | `transactions.returns.store` | admin |
| POST | `/transactions/{transaction}/exchange` | `transactions.exchange` | admin |
| POST | `/transactions/{transaction}/print-thermal` | `transactions.print-thermal` | auth (kasir: milik sendiri; printer thermal aktif) |
| GET | `/stock-adjustments` | `stock-adjustments.index` | admin |
| GET | `/stock-adjustments/create` | `stock-adjustments.create` | admin |
| POST | `/stock-adjustments` | `stock-adjustments.store` | admin |
| GET | `/stock-adjustments/export` | `stock-adjustments.export` | admin |
| POST | `/stock-adjustments/import` | `stock-adjustments.import` | admin |
| GET | `/reports` | `reports.index` | admin |
| GET | `/reports/export` | `reports.export` | admin |
| GET | `/reports/cash-flow` | `reports.cash-flow` | admin |
| GET | `/reports/balance-sheet` | `reports.balance-sheet` | admin |
| POST | `/reports/balance-sheet` | `reports.balance-sheet.store` (`kind`, `name`, `amount`, `date`) | admin |
| DELETE | `/reports/balance-sheet/{entry}` | `reports.balance-sheet.destroy` | admin |
| GET | `/product-photos/{product}` | `products.photo` | publik |
| GET | `/customers` | `customers.index` | auth |
| GET | `/customers/search` | `customers.search` | auth (JSON) |
| POST | `/customers` | `customers.store` | auth (form / JSON) |
| GET | `/customers/{customer}` | `customers.show` | auth |
| POST | `/customers/{customer}/debt-payments` | `customers.debt-payments.store` | auth |
| GET | `/debts` | `debts.index` | auth |
| GET/POST | `/branches` | `branches.index` / `store` | superadmin |
| PUT | `/branches/{branch}` | `branches.update` | superadmin |
| POST | `/branches/{branch}/switch` | `branches.switch` | superadmin |
| GET | `/stock-transfers` | `stock-transfers.index` | auth |
| POST | `/stock-transfers/{transfer}/receive` | `stock-transfers.receive` (`received[id barang]`), hanya cabang tujuan | auth |
| POST | `/stock-transfers` | `stock-transfers.store` | admin |
| POST | `/stock-transfers/{transfer}/cancel` | `stock-transfers.cancel`, hanya cabang pengirim | admin |
| GET/POST | `/shifts` | `shifts.index` / `store` | auth (kasir: milik sendiri) |
| GET | `/shifts/{shift}` | `shifts.show` | auth (kasir: milik sendiri) |
| POST | `/shifts/{shift}/movements` | `shifts.movements.store` | auth (kasir: milik sendiri) |
| POST | `/shifts/{shift}/close` | `shifts.close` | auth (kasir: milik sendiri) |
| GET/POST | `/attendances` | `attendances.index` / `store` | auth (kasir: milik sendiri) |
| PUT | `/attendances/{attendance}` | `attendances.update` (absen pulang) | auth (kasir: milik sendiri) |
| GET/POST | `/stock-counts` | `stock-counts.index` / `store` | auth |
| GET | `/stock-counts/{stockCount}` | `stock-counts.show` | auth |
| POST | `/stock-counts/{stockCount}/items` | `stock-counts.items.store` | auth |
| POST | `/stock-counts/{stockCount}/submission` | `stock-counts.submit` | auth |
| POST | `/stock-counts/{stockCount}/approval` | `stock-counts.approve` (stok disesuaikan) | admin |
| DELETE | `/stock-counts/{stockCount}` | `stock-counts.destroy` (batalkan) | admin |
| GET | `/transactions/{transaction}/labels` | `transactions.labels` | auth |
| GET | `/kitchen/tickets/{kitchenTicket}/labels` | `kitchen.labels` | auth |
| POST/DELETE | `/products/{product}/recipe-items[/{recipeItem}]` | `products.recipe-items.store` / `destroy` | admin |
| GET/POST | `/expiry` | `expiry.index` / `store` | admin |
| POST | `/expiry/{batch}/discard` | `expiry.discard` | admin |
| DELETE | `/expiry/{batch}` | `expiry.destroy` | admin |
| GET | `/products/labels` | `products.labels` | admin |
| GET | `/products/import` | `products.import` | admin |
| POST | `/products/import` | `products.import.store` (`file` CSV) | admin |
| GET | `/products/export` | `products.export` | admin |
| GET/PUT/DELETE | `/customers/{customer}[/edit]` | `customers.edit` / `update` / `destroy` | admin |
| GET | `/vouchers/check` | `vouchers.check` | auth (JSON) |
| GET/POST | `/vouchers` | `vouchers.index` / `store` | admin |
| GET/PUT/DELETE | `/vouchers/{voucher}[/edit]` | `vouchers.edit` / `update` / `destroy` | admin |
| GET/POST/PUT/DELETE | `/categories[/{category}]` | `categories.*` | admin |
| GET/POST/PUT/DELETE | `/modifier-groups[/{modifier_group}][/create\|/edit]` | `modifier-groups.*` | admin |
| GET/POST/PUT/DELETE | `/suppliers[/{supplier}]` | `suppliers.*` | admin |
| GET/POST | `/purchases[/create]` | `purchases.index` / `create` / `store` | admin |
| GET | `/purchases/{purchase}` | `purchases.show` | admin |
| POST | `/purchases/{purchase}/receipts` | `purchases.receipts.store` (`qty[id barang]`, `expires[id barang]`, `note`) | admin |
| POST | `/purchases/{purchase}/returns` | `purchases.returns.store` (`qty[id barang]`, `reason`, `note`) | admin |
| POST | `/purchases/{purchase}/refunds` | `purchases.refunds.store` (uang kembali dari supplier) | admin |
| GET/PUT | `/purchases/{purchase}[/edit]` | `purchases.edit` / `update` | admin |
| GET | `/purchases/{purchase}/print` | `purchases.print` | admin |
| GET | `/purchases/{purchase}/receipts/{receipt}/print`, `/purchases/{purchase}/returns/{return}/print` | `purchases.receipts.print` / `purchases.returns.print` | admin |
| GET/POST/PUT/DELETE | `/promotions[/{promotion}]` | `promotions.*` | admin |
| POST/DELETE | `/products/{product}/units[/{unit}]` | `products.units.store` / `destroy` | admin |
| GET | `/customer-display` | `customer-display` | auth |
| POST | `/qris-charges` | `qris-charges.store` (`amount`) | auth (JSON) |
| GET | `/qris-charges/{charge}` | `qris-charges.show` | auth (JSON) |
| POST | `/api/midtrans/notification` | `midtrans.notification` | publik, diperiksa lewat tanda tangan Midtrans |
| POST | `/purchases/{purchase}/cancel` | `purchases.cancel` | admin |
| POST | `/purchases/{purchase}/payments` | `purchases.payments.store` | admin |
| GET | `/activity-logs` | `activity-logs.index` | admin |
| GET/POST | `/backups` | `backups.index` / `store` | admin |
| GET | `/backups/{name}` | `backups.download` | admin |
| GET | `/expenses` | `expenses.index` | admin |
| GET | `/expenses/create` | `expenses.create` | admin |
| POST | `/expenses` | `expenses.store` | admin |
| GET | `/expenses/{expense}/edit` | `expenses.edit` | admin |
| PUT/PATCH | `/expenses/{expense}` | `expenses.update` | admin |
| DELETE | `/expenses/{expense}` | `expenses.destroy` | admin |
| GET | `/cash-closings` | `cash-closings.index` | admin |
| POST | `/cash-closings` | `cash-closings.store` | admin |
| GET | `/users` | `users.index` | admin |
| GET | `/users/create` | `users.create` | admin |
| POST | `/users` | `users.store` | admin |
| GET | `/users/{user}/edit` | `users.edit` | admin |
| PUT/PATCH | `/users/{user}` | `users.update` | admin |
| DELETE | `/users/{user}` | `users.destroy` | admin |
| GET | `/settings` | `settings.edit` | admin |
| PUT | `/settings` | `settings.update` | admin |
| GET | `/up` | – | health check |
| GET/POST | `/broadcasting/auth` | – | auth (otorisasi kanal privat `kitchen` untuk Reverb/Echo) |

## Payload JSON

### POST /kasir

Menerima JSON (field `order_*` & `open_bill_id` opsional):

```json
{
  "items": [
    { "product_id": 1, "qty": 2, "discount": 3000, "note": "Tanpa es" },
    { "product_id": 3, "qty": 1 }
  ],
  "cash": 100000,
  "payment_method": "cash",
  "discount": 5000,
  "tax_rate": 11,
  "order_type": "dine_in",
  "table_number": "5",
  "customer_name": "Budi",
  "order_note": "Cepat ya",
  "open_bill_id": null
}
```

### POST /kasir/open-bills

Menerima JSON (tanpa pembayaran; `open_bill_id` diisi untuk mengubah pesanan yang sudah ada):

```json
{
  "open_bill_id": null,
  "order_type": "dine_in",
  "table_number": "5",
  "customer_name": "Budi",
  "note": "Satu tanpa gula",
  "items": [{ "product_id": 1, "qty": 2, "discount": 0, "note": "Tanpa gula" }]
}
```

### Gabung & pisah pesanan

`POST /kasir/open-bills/{openBill}/merge` menggabungkan pesanan lain ke `openBill` (tujuan), dengan body `{ "source_bill_id": 12 }`. Respons: `open_bill` (tujuan setelah digabung) dan `removed_bill_id`.

`POST /kasir/open-bills/{openBill}/split` memisahkan item ke pesanan baru, dengan body:

```json
{
  "items": [{ "open_bill_item_id": 7, "qty": 1 }]
}
```

Respons: `open_bill` (pesanan asal, sisa item) dan `split_bill` (pesanan baru hasil pisah).

### Split payment

Mode **split payment** (tanpa `cash`/`payment_method`):

```json
{
  "items": [{ "product_id": 1, "qty": 2 }],
  "payments": [
    { "method": "cash", "amount": 20000 },
    { "method": "qris", "amount": 19960 }
  ],
  "discount": 0,
  "tax_rate": 11
}
```

### Aturan field & respons

- Mode lama tetap didukung: `payment_method` (`cash` default, `qris`, `transfer`, `card`, `credit`) + `cash`. Untuk non-tunai, `cash` di server otomatis disamakan dengan total dan `change` menjadi 0.
- `payments` berisi satu atau lebih `{ method, amount }` (min. 1). Total pembayaran harus ≥ total belanja; total non-tunai tidak boleh > total; kelebihan menjadi `change` dan hanya boleh berasal dari tunai.
- `credit` (kasbon) wajib disertai `customer_id`; nilainya ditambahkan ke `customers.debt`.
- `transactions.payment_method` bernilai `mixed` (`Gabungan`) bila ada lebih dari satu metode pembayaran.
- `discount` opsional (nominal rupiah, tidak boleh melebihi subtotal setelah diskon item); `tax_rate` opsional 0–100 (persen PPN dari subtotal setelah diskon item dan diskon transaksi).
- `items[].modifier_ids` opsional (ID opsi varian/tambahan); harga baris = harga produk + total harga opsi. `customer_id`, `redeem_points`, dan `voucher_code` opsional untuk member, tukar poin, dan voucher.
- `items[].unit_id` opsional (ID satuan pak/dus produk itu); `qty` menjadi jumlah pak/dus. Promo dihitung server dan tidak dikirim. `payments[].qris_charge_id` opsional untuk QRIS otomatis; kodenya harus sudah dibayar dengan nominal yang sama dan belum dipakai.
- `client_id` opsional: penjualan dengan `client_id` yang sama hanya disimpan sekali, dan kiriman ulang mendapat jawaban transaksi yang sudah ada. `sold_at` (ISO 8601) dan `expected_total` dipakai penjualan offline: waktunya dibatasi 7 hari ke belakang, dan total yang berbeda ditolak (422). `session_key` (`{user}-{cabang}`) menolak penjualan dari halaman milik pengguna atau cabang lain.
- `items[].discount` opsional (nominal rupiah per baris item, tidak boleh melebihi `price × qty` baris tersebut). Bila produk yang sama dikirim beberapa kali, qty dan diskonnya digabung. Kolom `transactions.discount` menyimpan total diskon (diskon item + diskon transaksi).

Respons sukses berisi `id`, `receipt_no`, `date`, `items` (termasuk `discount` dan `net_subtotal`), `subtotal`, `discount`, `tax_rate`, `tax`, `total`, `cash`, `change`, `payment_method`, `payment_method_label`, `payments` (daftar `method`, `method_label`, `amount`), `receipt_url`, dan `whatsapp_url`.

### Cetak thermal

`POST /transactions/{transaction}/print-thermal` dan `POST /kitchen/tickets/{kitchenTicket}/print-thermal` tidak memerlukan body. Bila berhasil, pengguna diarahkan kembali dengan pesan sukses (atau respons JSON sukses untuk request JSON). Bila printer thermal belum diaktifkan, alamat IP kosong, atau printer tidak dapat dihubungi, respons berupa **HTTP 422** (JSON) atau redirect dengan pesan error.

## Memeriksa rute

```bash
php artisan route:list --except-vendor
```

Tabel di atas mencakup seluruh rute aplikasi ditambah `/up` (health check) dan `/broadcasting/auth` (dari framework).
