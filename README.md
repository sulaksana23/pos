# POS Laravel Rust

English | [Bahasa Indonesia](README.id.md)

[![CI](https://github.com/sulaksana23/pos/actions/workflows/ci.yml/badge.svg)](https://github.com/sulaksana23/pos/actions/workflows/ci.yml)
[![Version](https://img.shields.io/badge/version-0.18.0-0891b2)](CHANGELOG.md)

A point of sale for cafes and restaurants: cashier, table QR ordering, kitchen board, stock, purchasing and reports. Built with Laravel for Rust, React and PostgreSQL. The interface is in Indonesian.

The PHP version is on the [`php-laravel` branch of pos](https://github.com/sulaksana23/pos/tree/php-laravel).

![A sale from start to finish: pick items, choose options, take payment, print the receipt, and the order reaches the kitchen](docs/images/demo.gif)

[Features](#features) | [Flow](#flow) | [Quick start](#quick-start) | [Technology](#technology) | [Current limits](#current-limits)

*Every name, sale and figure in these screenshots is sample data. The menu is grouped into Penjualan (sales), Pelanggan & Promo, Produk & Stok, Keuangan (finance) and Sistem.*

## Features

### Restaurant or shop

Each branch is either a restaurant or a shop, set by the superadmin under **Cabang → Jenis usaha**, so one app can run a café and a retail shop side by side. A **Restoran / Kafe** gets dine-in, tables, the kitchen board, reservations, unpaid orders and table QR ordering. A **Toko (retail)** gets a plain counter: every sale is takeaway, nothing is sent to the kitchen, and those menus and pages are gone. New branches start as a restaurant.

The **superadmin** owns the shop: they switch between branches from the top bar (each shows *Resto* or *Toko*) and get the matching cashier. Admins and cashiers stay in their own branch. On upgrade, the first admin becomes the superadmin.

### Cashier

Dine-in, takeaway and delivery, with options, notes, discounts, vouchers, member points and tax. Take cash, QRIS, transfer, card or a mix. Unpaid orders keep their member and can be moved to another table, merged or split.

A second window, opened with **Buka layar pelanggan**, faces the customer: it shows each item, the promotion on it, the total and the change, fed straight from the cashier's tab of the same browser.

![Customer display](docs/images/layar-pelanggan.png)

![Receipt after payment](docs/images/struk.png)

### Cashier controls

Set in Pengaturan (Settings) and on each customer:

- **Discount limit.** A cashier's manual discounts stop at a percent of the subtotal (up to 100%, the default). Admins aren't limited. Every manual discount is written to the activity log.
- **Cash rounding.** Cash totals round down to Rp100, Rp500 or Rp1.000, or not at all. The rounding is printed on the receipt; QRIS, transfer and card pay the exact total.
- **Kasbon limit.** Each customer can have a store-credit limit; a sale that would take their debt past it is refused.
- **Receipt numbers** follow the day of sale, like `TRX-20261224-0001`. Other branches carry their number, like `TRX-2-20261224-0001`, so each counts on its own.

### Offline sales

When the server can't be reached, the cashier page keeps selling and prints a temporary receipt. The sales wait on that device, are sent by themselves once it is back, and are never recorded twice. A sale the server refuses stays in the list to be corrected or deleted. Offline sales keep the total printed for the customer and the day they were made, even when stock ran out meanwhile or a cashier's discount was over the limit; both are logged for review.

### Phones and tablets

The sidebar stays hidden until the menu button is pressed, which leaves the whole screen for selling. Phones also get five shortcuts at the bottom, and long lists show as cards.

The basket and product options rise from the bottom and are pulled down to close. Slide a basket item to the left to remove it, and pull a page down to reload it.

![Cashier, product options, slide to remove and page skeleton on a phone](docs/images/ponsel.png)

### Starting from an empty shop

The dashboard lists the first steps until the first sale is recorded. Products can be brought in all at once from Excel as a CSV file, and the same file can be exported again to change many prices.

![First steps on the dashboard](docs/images/langkah-awal.png)

![Importing products from CSV](docs/images/impor-produk.png)

### Product photos

Upload a photo from the product page. It is shrunk on the device first, then shown at the cashier and on the table menu.

### Recipes and ingredients

Mark a product as **Bahan baku** (ingredient) and give it a unit, like gram or ml: it is bought, stocked, transferred and counted like any product, but never shown at the till or on the table menu. Then give a menu item a recipe on its edit page, for example a Kopi Susu with 18 g of coffee and 150 ml of milk.

- Each sale takes the ingredients from stock, and a void or return puts them back.
- The cost of a sale is worked out from the recipe, so profit in the reports follows the ingredient prices.
- The cashier and the table menu show how many portions the ingredients still make, and a sale needing more is refused. Offline sales are still taken and logged for review.
- Low-stock warnings and restock suggestions look at the ingredients, counting what the recipes used.

A void or return uses the recipe as it is now, so change a recipe rather than delete it while its sales may still come back.

![Recipe with its cost per portion](docs/images/resep.png)

### Stock counts (stok opname)

Anyone at the branch starts a count under **Stok Opname**, scans or searches each product and types what is on the shelf. Staff never see the system's number while counting. Once sent, an admin sees the system stock, the difference per product and what it is worth, then approves or cancels.

Approval adds each difference to the stock as it is then, so sales made while counting are kept, and logs it as a *Stok opname* adjustment. A branch runs one count at a time. Recipe items aren't counted; their ingredients are.

![Stock count waiting for approval](docs/images/stok-opname.png)

### Barcodes and wholesale prices

Scan a product with a USB or Bluetooth scanner to add it to the basket. Print barcode labels from the Products page. A wholesale price applies by itself once the basket reaches its quantity.

![Barcode label sheet](docs/images/label.png)

### Automatic promotions

Buy X get Y free, or a percent off, for one product, a category or everything. Limit a promotion to dates, to hours (happy hour, overnight included), or both. The cashier enters no code: each line gets the promotion that takes the most off, shown in the basket and named on the receipt.

![Automatic promotions](docs/images/promo.png)

### Packs and boxes

Sell a product by the piece and also by the pack or box, each with its own price and barcode (for example, a box of 40 noodles). Stock is kept in single pieces, so selling a box takes 40, and a return or void puts 40 back. An order with a box can also be saved and paid later.

### QRIS with a generated code

Set `POS_MIDTRANS_SERVER_KEY` and a QRIS sale shows a code for the exact total from [Midtrans](https://midtrans.com). The cashier screen watches for the payment and completes the sale once it settles. A code pays for one sale only, for the amount it was made for. Without a key, QRIS is recorded by the cashier as before.

### Store credit (kasbon)

Put all or part of a sale on a customer's tab, record payments, and send a reminder or a receipt over WhatsApp. Only money that was actually paid counts in cash flow and cash closing.

![Customers with unpaid store credit](docs/images/kasbon.png)

### Table QR ordering

Customers scan the QR code on their table, choose items and options, and follow the order status. They pay at the counter, or right there with QRIS when Midtrans is set up; the order then becomes a sale by itself.

![Menu, options and order status on a phone](docs/images/pesan-mandiri.png)

![Table QR card ready to print](docs/images/qr.png)

### Branches

Run several shops from one app. Stock, cash, tables and local time are kept per branch, while products and customers are shared. A branch can set its own price for a product. Stock sent to another branch enters only after that branch counts it, and any shortage is recorded.

![Report across every branch](docs/images/cabang.png)

![Sending stock to another branch](docs/images/kirim-stok.png)

### Cashier shifts

Each cashier opens a shift with a starting float and closes it with the cash they counted. The difference shows per person.

- **Blind count.** While the shift is open, a cashier sees only the starting float, not how much should be in the drawer. They count the cash and close the shift; the breakdown and the difference show once it is closed. Admins see the figures all along.
- **Every handover is closed.** A branch has one open shift at a time: the next cashier opens theirs only after the previous shift, whoever it belongs to, is closed. Only that cashier or an admin can close it.
- **Yesterday's shift comes first.** A shift left open from an earlier day sends the cashier page to that shift, and new sales are refused, until it is closed. Offline sales that sync late are still taken.
- **Admins at the till.** An admin with an open shift closes it before opening the dashboard or any management page. The cashier page and actions such as voids keep working.

![A cashier shift in progress](docs/images/shift.png)

### Attendance

Staff clock in and out under **Absensi**; opening a cashier shift clocks the cashier in too. Each person sees their own days. Admins see everyone at the branch, with the times and total hours per person for the dates they choose, ready for payroll. Anyone can clock themselves out, and an admin can clock out someone who forgot.

![Attendance with hours per person](docs/images/absensi.png)

### Expiry dates

Record dates as goods arrive, see what has expired or soon will, and take it out of stock. The quantity left per date is an estimate that assumes the oldest goods sell first.

![Expired and soon to expire goods](docs/images/kedaluwarsa.png)

### Cup labels

Print a sticker for every cup or package from the receipt after payment (**Cetak label gelas**), from a sale's page (**Label**), or from a ticket on the kitchen board before it is paid. Each label shows the item, its options without prices, the note, the order (table or customer), the last digits of its number and the time, numbered like 2/3. Choose 58 × 40, 50 × 30 or 40 × 30 mm; the choice is kept on that device. Labels print through the browser on any label printer it can use.

![Cup labels ready to print](docs/images/label-gelas.png)

### Kitchen

Tickets move from queued to cooking, ready and done, and new orders appear by themselves.

![Kitchen ticket board](docs/images/dapur.png)

### Tables and reservations

See which tables are occupied or reserved, and record bookings.

![Tables with open orders and reservations](docs/images/meja.png)

### Dashboard and reports

Sales, profit, best sellers, cash flow and CSV export. Each cashier can have a commission rate and a monthly sales target (set on the user); the report shows the commission earned and progress against the target for the chosen dates.

Every evening, `pos:daily-report` sends each branch's sales, profit, expenses, low stock and expiring batches by email, Telegram, or both. The backup runs on its own every night too, and can be copied to a second folder (`POS_BACKUP_COPY_PATH`).

![Dashboard](docs/images/dashboard.png)

![Sales report](docs/images/laporan.png)

### Balance sheet

**Neraca** shows what each branch owns, what it owes and what is left as equity, from its cash, stock, store credit and supplier debts. Opening balances, equipment, loans and tax payments are typed in.

### Returns, exchanges and voids

Stock, vouchers and points adjust automatically, also when only part of a sale comes back. An exchange can pick the options of the new item.

![Sale detail with return, exchange and void](docs/images/detail.png)

### Purchasing and cash closing

Purchase orders carry a **not after** date: goods arriving later are refused. Deliveries are recorded as goods received notes (`GRN-…`) and may come in parts; a short order can be closed so the bill follows what arrived. Goods can go back to the supplier as a return to vendor (`RTV-…`), which takes the stock out and lowers the debt. If you already paid too much, including a down payment on a cancelled order, the money the supplier pays back is recorded on that order and counts in cash flow. Each supplier has its own credit terms that fill in the due date.

Goods can be bought by the box and enter stock as pieces. An order can be changed until its goods arrive, printed along with its delivery and return notes, or sent to the supplier over WhatsApp.

Record supplier purchases and what you owe, then match the cash drawer each day. **Isi dari stok menipis** fills a new purchase with every product at or under its minimum, enough for two weeks of last month's sales or twice the minimum, whichever is more.

![Purchase filled from low stock](docs/images/usulan-belanja.png)

![Daily cash closing](docs/images/tutup-kasir.png)

<details>
<summary>More screens</summary>

![Reservations](docs/images/reservasi.png)

![Products](docs/images/produk.png)

![Options and extras](docs/images/varian.png)

![Voucher](docs/images/voucher.png)

![Cash flow](docs/images/arus-kas.png)

![Purchases](docs/images/pembelian.png)

![Sign in](docs/images/login.png)

![Customers and points](docs/images/pelanggan.png)

![Categories](docs/images/kategori.png)

![Stock adjustments](docs/images/stok.png)

![Suppliers](docs/images/supplier.png)

![Operating expenses](docs/images/beban.png)

![Users](docs/images/pengguna.png)

![Store and printer settings](docs/images/pengaturan.png)

![Activity log](docs/images/log-aktivitas.png)

![Backup](docs/images/backup.png)

</details>

Also included: stock adjustments with CSV import and export, ESC/POS thermal printing, an activity log, scheduled backups, administrator and cashier roles, and home-screen install (PWA).

### Access

| Area | Superadmin | Administrator | Cashier |
| --- | --- | --- | --- |
| Dashboard | Yes | Yes | No, sent to the cashier page |
| Cashier, open bills, reservations, kitchen | Yes | Yes | Yes |
| Customers and store credit payments | Yes | Yes | Yes |
| Branches | All, can switch | Their own | Their own |
| New branches and each branch's business type | Yes | No | No |
| Sending stock, branch prices | Yes | Yes | No |
| Receive stock sent to the branch | Yes | Yes | Yes, with a badge on *Kirim Stok* while a transfer waits |
| Cashier shifts | All | All | Own only, blind count while open |
| Attendance | All, with hours per person | All, with hours per person | Own only |
| Product costs (HPP) | Yes | Yes | No, not sent to the cashier's device |
| Sales history | All | All | Their own |
| Voids, returns and exchanges | Yes | Yes | No |
| Stock counts | Count and approve | Count and approve | Count only, without the system's numbers |
| Products, recipes, stock, expiry dates, suppliers and purchases | Yes | Yes | No |
| Reports, balance sheet, expenses and cash closing | Yes | Yes | No |
| Users, settings, log and backups | Yes | Yes | No |
| Make or change a superadmin | Yes | No | No |

## Flow

From scanning the table code to payment:

![Table ordering flow](docs/diagram/en/pesan-mandiri.png)

<details>
<summary>Sale at the counter</summary>

![Sale at the counter](docs/diagram/en/penjualan.png)

</details>

<details>
<summary>Kitchen ticket status</summary>

![Kitchen ticket status](docs/diagram/en/tiket-dapur.png)

</details>

<details>
<summary>Returns, exchanges and voids</summary>

![Returns, exchanges and voids](docs/diagram/en/retur-void.png)

</details>

<details>
<summary>Purchasing and cash closing</summary>

![Purchasing and cash closing](docs/diagram/en/pembelian-tutup-kasir.png)

</details>

<details>
<summary>Architecture</summary>

![Architecture](docs/diagram/en/arsitektur.png)

</details>

All diagrams can be edited in [draw.io](https://app.diagrams.net) with [pos-rust-en.drawio](docs/diagram/pos-rust-en.drawio).

## Quick start

You need Rust 1.99 or later, Node.js 22.18 or later, and PostgreSQL.

```sh
git clone https://github.com/sulaksana23/pos.git
cd pos
npm install
cp .env.example .env            # set DATABASE_URL
cargo run -- key:generate
cargo run -- migrate
cargo run -- db:seed            # sample data, for your own computer only
npm run dev                     # http://localhost:8000
```

Sign in with `admin@pos.test` and the password `password`.

> **Don't run `db:seed` on a live server.** It creates an administrator with the password shown here. Without sample data, the first account registered at `/register` becomes the administrator, then registration closes. To clear the sample data on your own computer, run `cargo run -- migrate:fresh`; it deletes everything.

| Command | What it does |
| --- | --- |
| `cargo run -- reverb:start` | Run live updates for the kitchen board |
| `cargo run -- schedule:work` | Run the daily backup and daily report on schedule |
| `cargo run -- pos:daily-report` | Send today's report now (`--date 2026-12-24` for another day) |
| `cargo test` | Run the 351 tests; needs PostgreSQL |
| `cargo clippy --all-targets` | Check the Rust code |
| `npm run check` | Check frontend formatting and types |
| `npm run build` | Build the frontend for production |
| `cargo run -- pos:backup` | Create a backup |
| `cargo run -- pos:restore <file>` | Restore a backup; replaces all current data |

### Settings in `.env`

| Variable | What it does | Default |
| --- | --- | --- |
| `SERVER_HOST` | Address the app listens on; `0.0.0.0` lets phones on the same Wi-Fi reach it | `127.0.0.1` |
| `SERVER_PORT` | Port the app listens on | `8000` |
| `POS_TIMEZONE` | Shop time zone until one is chosen in Pengaturan | `Asia/Makassar` |
| `POS_BACKUP_TIME`, `POS_BACKUP_KEEP` | When the nightly backup runs, and how many to keep | `23:30`, `14` |
| `POS_BACKUP_COPY_PATH` | A second folder that gets a copy of every backup, such as another disk or a mounted cloud drive | empty |
| `POS_REPORT_TIME` | When the daily report goes out, shop time | `21:00` |
| `POS_REPORT_EMAILS` | Comma-separated addresses for the daily report (uses the `MAIL_*` settings) | empty |
| `POS_TELEGRAM_BOT_TOKEN`, `POS_TELEGRAM_CHAT_ID` | Telegram bot and chat for the daily report | empty |
| `POS_MIDTRANS_SERVER_KEY` | Midtrans server key for QRIS with a generated code | empty |
| `POS_MIDTRANS_PRODUCTION` | Use Midtrans production instead of the sandbox | `false` |

For QRIS, set the Midtrans payment notification URL to `https://your-domain/api/midtrans/notification`. The cashier screen also checks the status itself, so payments still go through while the URL is not set.

## Technology

| Part | Uses |
| --- | --- |
| Server | Rust, Laravel for Rust 0.7 |
| Interface | React, Inertia, TypeScript, Tailwind CSS |
| Database | PostgreSQL |
| Live updates | Reverb (WebSocket) |

| Folder | Contents |
| --- | --- |
| `src/actions/` | Business rules: sales, orders, kitchen, returns, reports |
| `src/http/handlers/` | Page and form handlers |
| `src/models/` | Database models |
| `resources/js/pages/` | React pages |
| `database/` | Migrations and sample data |
| `tests/` | Tests for each feature |

### Phones and HTTPS without a server

To try the app from a phone over the internet, run a temporary [Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/do-more-with-tunnels/trycloudflare/) on the same computer:

```sh
cloudflared tunnel --url http://127.0.0.1:8003
```

It prints a random `https://….trycloudflare.com` address that changes on every restart, and works only while the computer is on. The app trusts the `X-Forwarded-*` headers only from `127.0.0.1`, so redirects stay on https behind the tunnel and nobody else on the network can fake them. Change the default `admin@pos.test` password before sharing the address. For a real shop, use a server with your own domain.

## Phone API

[POS Cashier](https://github.com/sulaksana23/pos-cashier), the Android cashier app, uses these endpoints. Sign in with a cashier's email and password at `POST /api/tokens`, then send the token as `Authorization: Bearer ...`. A token lasts 90 days and stops working when the account is deactivated or its password changes.

| Endpoint | What it does |
| --- | --- |
| `POST /api/tokens`, `DELETE /api/tokens/current` | Sign in and out |
| `GET /api/catalog` | Products, prices, options, stock, promotions and shop settings |
| `POST /api/sales` | Record a sale; one sent twice is saved once |
| `GET /api/shifts/current`, `POST /api/shifts`, `POST /api/shifts/{id}/close` | See, open and close the cashier's shift |

## Current limits

- **Time zone.** WIB, WITA or WIT. Each branch can use its own; left empty, it follows Pengaturan (Settings). WITA is the default; `POS_TIMEZONE` changes it.
- **WhatsApp** opens with the message filled in; staff press send themselves.
- **Transfer and card** payments are recorded by the cashier. QRIS is checked automatically only when Midtrans is set up.
- **Offline sales** take cash, transfer, card or static QRIS. Store credit, vouchers, points, open orders and Midtrans codes need the server. Reopening the cashier page while offline needs HTTPS (or `localhost`); without it, keep the page open.
- **The balance sheet** shows today's position, and equity is what remains after debts.
- **The customer display** works on the same computer and browser as the cashier screen.

## Licence

[MIT](LICENSE.md)
