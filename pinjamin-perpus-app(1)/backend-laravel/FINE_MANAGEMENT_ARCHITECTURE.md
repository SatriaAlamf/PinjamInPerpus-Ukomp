# Fine Management System - Architecture (Production Ready)

## 1. Scope
Sistem denda mendukung:
- Denda keterlambatan per hari, grace period, dan cap maksimum.
- Denda kerusakan (fixed atau percentage dari replacement cost).
- Denda kehilangan (replacement cost atau custom price).
- Denda tambahan manual oleh admin.
- Pembayaran manual dan payment gateway Midtrans sandbox.
- Retry payment, webhook sinkronisasi status, dan pemblokiran member otomatis saat ada tunggakan.

## 2. Database Structure

### Table: fine_cases
Representasi kasus denda per transaksi/library event.
- `id`
- `code` (unique)
- `member_id` FK -> members
- `borrowing_id` FK nullable -> borrowings
- `status` enum: `unpaid`, `pending`, `paid`, `failed`, `expired`, `cancelled`, `partially_paid`
- `origin` enum: `automatic`, `manual`
- `subtotal_amount`, `paid_amount`, `outstanding_amount`
- `currency`
- `issued_at`, `due_at`, `paid_at`
- `created_by_user_id` FK nullable -> users
- `notes`, `metadata`

### Table: fine_charges
Itemized charge per fine case (multi jenis denda dalam satu borrowing).
- `id`
- `fine_case_id` FK -> fine_cases
- `type` enum: `late`, `damage`, `lost`, `additional`
- `calculation_mode` enum: `per_day`, `fixed`, `percentage`, `replacement_cost`, `custom`
- `description`
- `quantity`, `unit_amount`, `percentage`, `reference_value`, `amount`
- `metadata`

### Table: fine_transactions
Riwayat pembayaran denda (manual / gateway).
- `id`
- `payment_code` (unique)
- `fine_case_id` FK -> fine_cases
- `member_id` FK -> members
- `method` enum: `manual`, `midtrans`
- `status` enum: `pending`, `paid`, `failed`, `expired`, `cancelled`
- `requested_amount`, `paid_amount`, `currency`
- `manual_method`, `notes`, `processed_by_user_id`
- `paid_at`, `expires_at`
- `gateway_provider`, `gateway_order_id`, `gateway_transaction_id`, `gateway_payment_type`, `gateway_raw_response`

### Table changes
- `members.is_blocked_by_fine` (boolean) untuk membedakan blokir manual vs blokir otomatis denda.
- `books.replacement_price` untuk basis perhitungan denda rusak/hilang berbasis replacement cost.

## 3. Core Services

### FineCalculatorService
Tanggung jawab:
- Hitung charge keterlambatan (`fine_per_day`, `fine_grace_days`, `max_fine_per_book`).
- Hitung charge kerusakan (`fine_damage_mode`, `fine_damage_percentage`, `fine_damaged`).
- Hitung charge kehilangan (`fine_lost_mode`, `fine_lost`, `book.replacement_price`).

### FineManagementService
Tanggung jawab:
- Generate denda otomatis saat return (`generateFromReturn`).
- Buat denda manual (`createManualFine`).
- Proses pembayaran manual (`applyManualPayment`).
- Sinkronisasi outstanding fines member + auto block/unblock (`syncMemberOutstandingFines`).

### MidtransService
Tanggung jawab:
- Buat transaksi Snap (`createSnapTransaction`).
- Persist pending payment (`storePendingTransaction`).
- Verifikasi signature webhook (`isValidSignature`).
- Mapping status Midtrans ke status internal (`mapGatewayStatus`).

## 4. API Endpoints

### Staff/Admin
- `GET /api/fines`
- `GET /api/fines/{fineCase}`
- `POST /api/fines/manual`
- `POST /api/fines/{fineCase}/pay-manual`
- `POST /api/fines/{fineCase}/pay-midtrans`
- `GET /api/fine-payments/{fineTransaction}/invoice`

### Mobile Member
- `GET /api/mobile/fines`
- `GET /api/mobile/fines/{fineCase}`
- `POST /api/mobile/fines/{fineCase}/pay-midtrans`

### Webhook
- `POST /api/payments/midtrans/webhook`

## 5. System Flow

### Return book and auto fine creation
```mermaid
flowchart TD
  A[Book Return Confirmed] --> B[FineCalculatorService Build Charges]
  B --> C{Any charge > 0?}
  C -- No --> D[Finish Return, Fine 0]
  C -- Yes --> E[Create fine_cases]
  E --> F[Create fine_charges itemized]
  F --> G[Recalculate subtotal/outstanding]
  G --> H[Sync member outstanding fines]
  H --> I{Outstanding > 0?}
  I -- Yes --> J[Auto block member]
  I -- No --> K[Keep/restore active]
  J --> L[Send fine notification]
  K --> L
```

### Midtrans payment and webhook sync
```mermaid
flowchart TD
  A[User initiate pay-midtrans] --> B[Create Snap token + pending fine_transaction]
  B --> C[User pays on Midtrans]
  C --> D[Midtrans webhook callback]
  D --> E[Verify signature]
  E -->|invalid| F[Reject callback]
  E -->|valid| G[Find fine_transaction by order_id]
  G --> H[Map status settlement/pending/expire/cancel]
  H --> I[Update fine_transaction]
  I --> J[Recalculate fine_case]
  J --> K[Sync member block status]
  K --> L[Send success/fail notification]
```

## 6. Security and Reliability
- Signature validation wajib di webhook sebelum update data.
- Nominal pembayaran tidak dipercaya dari client; sumber utama dari status/payment callback.
- Logging webhook invalid order/signature untuk audit.
- Idempotent update berdasarkan `gateway_order_id` unik.
- Retry payment: buat transaksi pending baru tanpa menghapus histori transaksi lama.
- Legacy compatibility: `members.fines` dan `borrowings.fine` tetap diupdate dari modul baru.

## 7. Configuration
Tambahkan `.env`:
- `MIDTRANS_SERVER_KEY`
- `MIDTRANS_CLIENT_KEY`
- `MIDTRANS_IS_PRODUCTION=false`
- `MIDTRANS_BASE_URL=https://app.sandbox.midtrans.com`
- `MIDTRANS_EXPIRY_MINUTES=60`

Fine policy via settings table:
- `fine_per_day`, `fine_grace_days`, `max_fine_per_book`
- `fine_damage_mode`, `fine_damage_percentage`, `fine_damaged`
- `fine_lost_mode`, `fine_lost`

## 8. Deployment Checklist
1. Jalankan migration baru.
2. Isi key Midtrans sandbox di `.env`.
3. Set webhook URL Midtrans ke `/api/payments/midtrans/webhook`.
4. Jalankan queue worker untuk notifikasi async jika mode queue aktif.
5. Verifikasi satu alur end-to-end: return -> fine created -> pay-midtrans -> webhook -> unblocked.
