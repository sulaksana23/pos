# POS: Point of Sale for Shops and Restaurants

English | [Bahasa Indonesia](README.id.md)

> This is the **Laravel (PHP)** version, on the `php-laravel` branch. The Rust version is at [pos-rust](https://github.com/sulaksana23/pos-rust).

A self-hosted point of sale for small and medium shops, cafes and restaurants, built with **Laravel 13**. It covers fast counter sales, table orders, **QR self-ordering**, a **live kitchen board**, **thermal printing**, stock and purchasing, members and vouchers, and profit and cash flow reports. It runs on your own network with Docker. The interface is in Indonesian.

[![CI](https://github.com/sulaksana23/pos/actions/workflows/ci.yml/badge.svg?branch=php-laravel)](https://github.com/sulaksana23/pos/actions/workflows/ci.yml?query=branch%3Aphp-laravel)
![Tests](https://img.shields.io/badge/tests-376_passed-16a34a)
[![Version](https://img.shields.io/badge/version-0.17.0-0891b2)](CHANGELOG.md)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-17-4169E1?logo=postgresql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_Compose-ready-2496ED?logo=docker&logoColor=white)

![Dashboard](docs/screenshots/02-dashboard.png)

[Features](#features) | [Screenshots](#screenshots) | [Flow](#flow) | [Quick start](#quick-start-docker) | [Configuration](#configuration) | [Access](#access) | [Documentation](#documentation) | [Tests](#tests-and-quality) | [Current limits](#current-limits)

*Names, sales and figures in the screenshots are demo data.*

## Features

**Sales**

- Product search, item and order discounts, tax and automatic change
- Product photos, shrunk on the device before upload
- Offline sales: the cashier page keeps working when the server is unreachable and sends the sales once, later
- Product import and export as CSV from Excel, and a first-steps list for new shops
- Barcode scanning and wholesale prices that apply by themselves
- Packs and boxes with their own price and barcode, and a customer-facing display
- Several branches, each a restaurant or a shop, with its own stock, cash, tables, local time and, where needed, prices; stock sent to another branch enters once it is counted there
- Cashier shifts with a blind cash count and difference per person, one open shift per branch
- Limits on cashiers' manual discounts, rounding of cash totals, and a kasbon limit per customer
- Cup labels for every item, from a sale or a kitchen ticket
- Expiry dates per delivery, with warnings and write-offs
- QRIS codes through Midtrans that close the sale once paid
- Cash, QRIS, transfer, card, store credit (kasbon) or split payments
- Receipts on 80 mm paper, a thermal printer or WhatsApp
- Sales history, voids, partial returns and exchanges

**Restaurant and kitchen**

- Dine-in, takeaway and delivery orders with item notes
- Open bills per table that can be moved, merged or split
- Table map, 90-minute reservation slots and QR self-ordering with order tracking
- Customers can pay a table order themselves with QRIS from the QR page (needs a Midtrans key)
- Live kitchen board, from queued to cooking to ready, with kitchen ticket printing

**Customers and promotions**

- Store credit with installments, a list of who owes, and WhatsApp reminders
- Members who earn and spend loyalty points, also on open bills; returns adjust the points
- Automatic promotions: buy X get Y or a percentage, by date and time of day
- Fixed or percentage vouchers with minimum spend, dates and usage limits

**Stock and purchasing**

- Products, categories, and paid options and extras
- Barcode label printing
- Recipes: a sale takes the ingredients from stock, and the cost follows their prices
- Stock counts where staff don't see the system's number and an admin approves the difference
- Stock adjustments, and CSV import and export
- Suppliers and purchase orders: restock suggestions, deliveries in parts, returns, refunds, printing and WhatsApp, with weighted average cost and balances owed

**Money and reports**

- Live dashboard over 7 to 30 days, a daily report by email or Telegram, and commission and targets per cashier
- Sales reports with gross and net profit, plus CSV export
- Balance sheet, cash flow, operating expenses and daily cash closing

**System and security**

- Staff attendance with hours per person
- Superadmin, administrator and cashier roles, rate limits and closed public registration
- Audit log, automatic daily backups with restore, and home-screen install (PWA)

## Screenshots

| Cashier | Options and extras |
| --- | --- |
| ![Cashier](docs/screenshots/03-kasir.png) | ![Options and extras](docs/screenshots/19-kasir-varian.png) |

| Store credit (kasbon) | Barcode labels |
| --- | --- |
| ![Store credit](docs/screenshots/31-kasbon.png) | ![Barcode labels](docs/screenshots/32-label-barcode.png) |

| Every branch | Stock transfers |
| --- | --- |
| ![Every branch](docs/screenshots/35-cabang.png) | ![Stock transfers](docs/screenshots/36-kirim-stok.png) |

| Cashier shift | Expiry dates |
| --- | --- |
| ![Cashier shift](docs/screenshots/33-shift-kasir.png) | ![Expiry dates](docs/screenshots/34-kedaluwarsa.png) |

| Kitchen board | Table map |
| --- | --- |
| ![Kitchen board](docs/screenshots/15-dapur.png) | ![Table map](docs/screenshots/16-meja.png) |

| Table QR ordering | Printable table QR |
| --- | --- |
| ![Table QR ordering](docs/screenshots/18-pesan-mandiri.png) | ![Printable table QR](docs/screenshots/17-qr-meja.png) |

| Reservations | Sale detail |
| --- | --- |
| ![Reservations](docs/screenshots/14-reservasi.png) | ![Sale detail](docs/screenshots/06-detail-transaksi.png) |

| Sales report | Cash flow |
| --- | --- |
| ![Sales report](docs/screenshots/08-laporan.png) | ![Cash flow](docs/screenshots/30-arus-kas.png) |

| Cash closing | 80 mm receipt |
| --- | --- |
| ![Cash closing](docs/screenshots/13-tutup-kasir.png) | ![80 mm receipt](docs/screenshots/07-struk.png) |

| Customer and points | Vouchers |
| --- | --- |
| ![Customer and points](docs/screenshots/23-detail-pelanggan.png) | ![Vouchers](docs/screenshots/24-voucher.png) |

| Automatic promotions | New purchase order |
| --- | --- |
| ![Automatic promotions](docs/screenshots/40-promo.png) | ![New purchase order](docs/screenshots/41-pembelian-baru.png) |

| Purchase and balance owed | Stock adjustments |
| --- | --- |
| ![Purchase and balance owed](docs/screenshots/27-detail-pembelian.png) | ![Stock adjustments](docs/screenshots/11-stok.png) |

| Store and printer settings | Audit log |
| --- | --- |
| ![Store and printer settings](docs/screenshots/12-pengaturan.png) | ![Audit log](docs/screenshots/28-audit-log.png) |

| Recipe | Stock count |
| --- | --- |
| ![Recipe](docs/screenshots/42-resep.png) | ![Stock count](docs/screenshots/43-stok-opname.png) |

| Attendance | Cup labels |
| --- | --- |
| ![Attendance](docs/screenshots/44-absensi.png) | ![Cup labels](docs/screenshots/45-label-gelas.png) |

![Cashier, basket, menu and transactions on a phone](docs/screenshots/39-ponsel.png)

All screenshots are in the [gallery](docs/galeri.md).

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

All diagrams can be edited in [draw.io](https://app.diagrams.net) with [pos-en.drawio](docs/diagram/pos-en.drawio).

## Quick start (Docker)

You need Docker with Docker Compose, Node.js 22 and Git.

```bash
git clone -b php-laravel https://github.com/sulaksana23/pos.git && cd pos
cp .env.example .env
docker compose up -d --build
docker compose exec -T app composer install
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate --seed --force
npm install && npm run build
```

Open **http://localhost:8081** and sign in with the demo account `admin@pos.test` and the password `password`.

> **Before real use,** change the demo password under **Pengguna** (Users) and replace the `REVERB_APP_*` credentials.

This starts `app` (PHP-FPM), `scheduler` (daily backup), `reverb` (WebSocket, port 8082), `nginx` (port 8081) and `db` (PostgreSQL, port 5433). To run without Docker you need PHP 8.4, Composer 2, PostgreSQL 17 and Node.js 22; see the [installation guide](docs/instalasi.md).

## Configuration

| Variable | Default | What it does |
| --- | --- | --- |
| `POS_TAX_RATE` | `0` | Default tax rate (%) |
| `POS_ALLOW_REGISTRATION` | `false` | Open public cashier registration |
| `POS_TIMEZONE` | `Asia/Makassar` | Store time zone until one is chosen in Pengaturan |
| `POS_BACKUP_TIME` | `23:30` | Daily backup time, in store time |
| `POS_BACKUP_KEEP` | `14` | Number of backups to keep |
| `POS_BACKUP_COPY_PATH` | empty | A second folder that gets a copy of every backup |
| `POS_REPORT_TIME`, `POS_REPORT_EMAILS`, `POS_TELEGRAM_*` | `21:00`, empty | Daily report by email or Telegram |
| `POS_MIDTRANS_SERVER_KEY`, `POS_MIDTRANS_PRODUCTION` | empty, `false` | QRIS codes through Midtrans; empty records QRIS by hand |
| `REVERB_APP_ID`, `_KEY`, `_SECRET` | `pos-local…` | Reverb credentials; change them in production |
| `VITE_REVERB_APP_KEY` | `${REVERB_APP_KEY}` | Leave empty to turn live updates off and use polling |
| `VITE_REVERB_HOST`, `VITE_REVERB_PORT` | `localhost`, `8082` | WebSocket address for browsers. Use the server's LAN address for other devices, then run `npm run build` |

Store details, receipt footer, points and the thermal printer are set in the app under **Pengaturan** (Settings).

## Access

| Area | Administrator | Cashier |
| --- | --- | --- |
| Dashboard | Yes | No, sent to the cashier page |
| Cashier, open bills, reservations, kitchen | Yes | Yes |
| Branches | Their own; superadmin all | Their own |
| Managing branches and superadmins | Superadmin only | No |
| Sending stock, branch prices | Yes | No |
| Receive stock sent to the branch | Yes | Yes |
| Cashier shifts | All | Own only, blind count while open |
| Attendance | All, with hours per person | Own only |
| Stock counts | Count and approve | Count only, without the system's numbers |
| Expiry dates | Yes | No |
| View products; view and add customers; record kasbon payments | Yes | Yes |
| Sales history and receipts | All | Their own |
| Voids, returns and exchanges | Yes | No |
| Products, recipes, stock, suppliers and purchases | Yes | No |
| Tables, promotions, vouchers, editing customers | Yes | No |
| Reports, balance sheet, cash flow, expenses and cash closing | Yes | No |
| Users, settings, audit log and backups | Yes | No |

The self-ordering page is public, but only opens with an active table's QR token.

## Documentation

These documents are in Indonesian.

| Document | Contents |
| --- | --- |
| [Features](docs/fitur.md) | Every feature and permission in detail |
| [Installation](docs/instalasi.md) | Docker and local setup, live updates, printers, backups, troubleshooting |
| [Architecture](docs/arsitektur.md) | Structure, database and technical notes |
| [API](docs/api.md) | Routes and sample JSON |
| [Testing](docs/pengujian.md) | Test suite and CI |

## Tests and quality

```bash
php artisan test --compact                      # 376 tests, in-memory SQLite
vendor/bin/pint                                 # code format
vendor/bin/phpstan analyse --memory-limit=1G    # Larastan level 5
```

[GitHub Actions](.github/workflows/ci.yml) runs these with `composer audit` and the asset build.

## Current limits

- Each installation uses one time zone (WIB, WITA or WIT), chosen under Pengaturan (Settings). The database stores UTC.
- WhatsApp opens with the message filled in; staff press send themselves.
- Offline sales take cash, transfer, card or static QRIS. Store credit, vouchers, points, open bills and Midtrans codes need the server. Reopening the cashier page while offline needs HTTPS (or `localhost`); without it, keep the page open.
- The balance sheet shows today's position. Opening balances, equipment and loans are typed in, and equity is what remains.
- Direct thermal printing works with network ESC/POS printers. USB and Bluetooth printers use the browser's print dialog.
- Backups stay on the same server unless `POS_BACKUP_COPY_PATH` points to another disk.

## Support

Made by **Bali Tech Solution**. If it helps your business, you can [support it on Trakteer](https://trakteer.id/bali_techsolution).
