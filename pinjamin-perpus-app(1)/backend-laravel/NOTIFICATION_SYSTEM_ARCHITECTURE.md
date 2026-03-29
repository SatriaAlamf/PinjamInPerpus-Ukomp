# PinjamInPerpus Notification System (Hybrid Email + Push)

## 1) Arsitektur Sistem

```text
[Borrowing / Book / Account Domain]
        |
        | emits domain event
        v
[NotificationEventPublisher]
        |
        v
[NotificationTriggered Event]
        |
        v
[QueueNotificationDispatch Listener]
        |
        v
[DispatchNotificationJob]  ---> (retry with backoff)
        |
        v
[NotificationOrchestratorService]
   |           |             |
   |           |             +--> [NotificationPreferenceRepository]
   |           +-----------------> [FcmService -> FCM HTTP v1]
   +-----------------------------> [Mail -> SMTP Provider]
        |
        +--> [notifications] (in-app timeline)
        +--> [notification_logs] (delivery audit)
        +--> [device_tokens] (multi-device push)

Scheduler:
[notifications:borrowing-reminders] daily 07:00
   -> emit BOOK_DUE_REMINDER / BOOK_OVERDUE
```

## 2) Flow Notifikasi Event ke User

1. Domain action terjadi (pinjam, approve, reject, return, reminder harian).
2. Domain publish event melalui NotificationEventPublisher.
3. Event ditangkap listener dan masuk queue notifications.
4. Job memproses event via NotificationOrchestratorService.
5. Service cek preference user, rate limit anti-spam, dan compose content.
6. Kirim ke channel aktif: in-app, push FCM, email SMTP.
7. Simpan histori utama di notifications dan delivery detail di notification_logs.
8. Android menerima push real-time, simpan/open context saat notifikasi diklik.

## 3) Struktur Folder (Tambahan Utama)

```text
backend-laravel/
  app/
    Console/Commands/
      SendBorrowingReminderNotifications.php
    Enums/
      NotificationChannel.php
      NotificationEventType.php
    Events/
      NotificationTriggered.php
    Http/Controllers/Api/
      NotificationPreferenceController.php
    Jobs/
      DispatchNotificationJob.php
    Listeners/
      QueueNotificationDispatch.php
    Mail/
      LibraryEventNotificationMail.php
    Models/
      DeviceToken.php
      NotificationLog.php
      NotificationPreference.php
    Observers/
      BorrowingObserver.php
    Providers/
      EventServiceProvider.php
    Repositories/
      DeviceTokenRepository.php
      NotificationPreferenceRepository.php
    Services/Notifications/
      NotificationContentBuilder.php
      NotificationEventPublisher.php
      NotificationOrchestratorService.php
      NotificationRateLimiterService.php
  config/
    notifications.php
  database/migrations/
    2026_03_29_000101_add_delivery_columns_to_notifications_table.php
    2026_03_29_000102_create_notification_logs_table.php
    2026_03_29_000103_create_device_tokens_table.php
    2026_03_29_000104_create_notification_preferences_table.php
  resources/views/emails/notifications/
    library-event.blade.php

mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/
  data/remote/
    ApiService.kt
  data/remote/response/
    NotificationResponse.kt
  notification/
    PinjamInFirebaseMessagingService.kt
    NotificationHelper.kt
  ui/navigation/
    Navigation.kt
  MainActivity.kt
```

## 4) Implementasi Backend (Laravel)

Core implementation yang sudah ditambahkan:
- Event-driven pipeline: NotificationTriggered -> Listener -> Queue Job.
- Centralized handler: NotificationOrchestratorService.
- Multi-channel send: in-app + push + email.
- Retry: DispatchNotificationJob tries=5, backoff bertahap.
- Rate limiting anti-spam: NotificationRateLimiterService.
- Preference channel per user: notification_preferences.
- Multi-device token management: device_tokens.
- Delivery audit: notification_logs.
- Daily scheduler: notifications:borrowing-reminders.

## 5) Contoh Komponen Kunci

### Event emitter / publisher
- File: app/Services/Notifications/NotificationEventPublisher.php
- Method: publish(memberId, eventType, payload, channels, idempotencyKey)

### Notification service (centralized)
- File: app/Services/Notifications/NotificationOrchestratorService.php
- Tugas:
  - Resolve channel berdasar preference
  - Apply rate limit
  - Build content dinamis
  - Kirim email/push
  - Simpan logs dan status delivery

### Email sender
- File: app/Mail/LibraryEventNotificationMail.php
- Template: resources/views/emails/notifications/library-event.blade.php

### Push sender
- File: app/Services/FcmService.php
- Sudah di-upgrade untuk multi-device token (device_tokens + fallback members.fcm_token)

## 6) Template Email HTML

Template modern dan responsive ada di:
- resources/views/emails/notifications/library-event.blade.php

Template mendukung dynamic content:
- nama member
- judul pesan
- isi pesan
- detail buku/jatuh tempo/denda (jika ada)

## 7) Contoh Payload Push Notification

```json
{
  "message": {
    "token": "<fcm-device-token>",
    "data": {
      "notification_id": "125",
      "title": "Pengingat Jatuh Tempo Peminjaman",
      "message": "Atomic Habits akan jatuh tempo pada 30 Mar 2026 (H-1).",
      "type": "due_reminder",
      "member_id": "17",
      "borrowing_id": "88",
      "book_id": "11",
      "sent_at": "2026-03-29T09:10:00+07:00"
    },
    "android": {
      "priority": "high",
      "ttl": "86400s"
    }
  }
}
```

## 8) Contoh API Endpoint (REST)

### Existing + compatibility
- POST /api/member/fcm-token
- DELETE /api/member/fcm-token

### Endpoint baru
- GET /api/member/notification-preferences
- PUT /api/member/notification-preferences
- POST /api/member/device-tokens
- DELETE /api/member/device-tokens

### Payload contoh update preferences
```json
{
  "email_enabled": true,
  "push_enabled": true,
  "in_app_enabled": true,
  "quiet_hours_start": "22:00",
  "quiet_hours_end": "06:00",
  "time_zone": "Asia/Jakarta"
}
```

### Payload contoh register device token
```json
{
  "token": "fcm_token_xxx",
  "platform": "android",
  "device_name": "Pixel 7",
  "app_version": "1.0.0"
}
```

## 9) Database Schema (SQL Konseptual)

```sql
-- notifications (existing, extended)
ALTER TABLE notifications
ADD COLUMN event_type VARCHAR(80) NULL,
ADD COLUMN channel VARCHAR(100) NULL,
ADD COLUMN delivery_status ENUM('pending','sent','failed') DEFAULT 'pending',
ADD COLUMN sent_at TIMESTAMP NULL,
ADD COLUMN failed_at TIMESTAMP NULL,
ADD COLUMN error_message TEXT NULL,
ADD COLUMN idempotency_key VARCHAR(191) NULL UNIQUE;

-- notification_logs
CREATE TABLE notification_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  notification_id BIGINT UNSIGNED NULL,
  member_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  channel ENUM('in_app','email','push') NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempt SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  error_message TEXT NULL,
  response_payload JSON NULL,
  sent_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  INDEX idx_member_event (member_id, event_type),
  INDEX idx_channel_status (channel, status)
);

-- device_tokens
CREATE TABLE device_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id BIGINT UNSIGNED NOT NULL,
  token VARCHAR(500) NOT NULL UNIQUE,
  platform ENUM('android','ios','web') NOT NULL DEFAULT 'android',
  device_name VARCHAR(100) NULL,
  app_version VARCHAR(50) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_used_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  INDEX idx_member_active (member_id, is_active)
);

-- notification_preferences
CREATE TABLE notification_preferences (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id BIGINT UNSIGNED NOT NULL UNIQUE,
  email_enabled TINYINT(1) NOT NULL DEFAULT 1,
  push_enabled TINYINT(1) NOT NULL DEFAULT 1,
  in_app_enabled TINYINT(1) NOT NULL DEFAULT 1,
  quiet_hours_start VARCHAR(5) NULL,
  quiet_hours_end VARCHAR(5) NULL,
  time_zone VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL
);
```

## 10) Best Practices Production

1. Queue dan worker
- Gunakan Redis queue + Supervisor/Horizon untuk worker.
- Pisahkan queue notifications agar throughput stabil.

2. Idempotency
- Gunakan idempotency_key agar event berulang tidak kirim ganda.

3. Observability
- Index di notification_logs.
- Dashboard metrik: sent rate, fail rate, retry rate, latency per channel.

4. Reliability
- Retry dengan exponential-ish backoff.
- Circuit breaker jika provider email/FCM sedang error massal.

5. Security
- Token FCM dianggap secret, jangan expose ke log penuh.
- Validate ownership untuk endpoint token/preference.

6. Scale
- Kirim push batch dengan topic bila broadcast besar.
- Gunakan chunking untuk fan-out notifikasi massal.

7. Anti spam
- Cooldown per event-type per user (implemented).
- Tambah global daily cap per user jika diperlukan.

8. Data retention
- Arsipkan notification_logs lama ke cold storage.

## 11) Bagian Android

Sudah diimplementasikan:
- Terima push via PinjamInFirebaseMessagingService.
- Simpan/sinkron FCM token ke backend.
- Tampilkan system notification via NotificationHelper.
- Handle klik notifikasi:
  - Intent membawa open_notifications=true
  - MainActivity meneruskan ke Navigation
  - App diarahkan ke layar Notification.

## 12) Fitur Tambahan

- In-app notification: memakai tabel notifications (sudah).
- Badge counter: endpoint unread-count sudah tersedia.
- Real-time: push FCM real-time sudah aktif.
- Queue: async jobs via Laravel Queue sudah aktif.
- Multi-language: tinggal menambah translator layer di NotificationContentBuilder.

---

## 13) Setup Firebase (Step-by-Step)

### 1. Membuat project di Firebase
1. Buka Firebase Console.
2. Klik Add project.
3. Isi nama project, misal PinjamInPerpus.
4. Selesaikan wizard sampai project aktif.

### 2. Mengaktifkan FCM
1. Masuk ke project Firebase.
2. Buka menu Build -> Messaging.
3. Pastikan Cloud Messaging API aktif.

### 3. Mendapatkan server key / credentials
Rekomendasi production: FCM HTTP v1 pakai Service Account.
1. Firebase Console -> Project Settings -> Service accounts.
2. Klik Generate new private key.
3. Simpan JSON ke backend (contoh: storage/app/firebase/service-account.json).
4. Set env backend:
   - FCM_PROJECT_ID=<project-id>
   - FCM_CREDENTIALS_PATH=storage/app/firebase/service-account.json

Legacy server key (fallback) sudah didukung, tapi tidak direkomendasikan untuk jangka panjang.

### 4. Setup Android (google-services.json)
1. Firebase Console -> Project Settings -> General.
2. Tambah Android app dengan package name yang sama persis.
3. Download google-services.json.
4. Letakkan di mobileandroid/app/google-services.json.

### 5. Generate SHA-1
Gunakan salah satu:
- Debug key:
  - Jalankan di terminal:
    keytool -list -v -alias androiddebugkey -keystore %USERPROFILE%\.android\debug.keystore -storepass android -keypass android
- Atau via Gradle signingReport:
  - cd mobileandroid
  - .\gradlew signingReport

Masukkan SHA-1 ke Firebase Android app settings.

### 6. Test kirim notifikasi
1. Jalankan backend + queue worker:
   - php artisan queue:work --queue=notifications
2. Jalankan aplikasi Android di device/emulator.
3. Login user, pastikan token terdaftar ke backend.
4. Dari Firebase Console -> Messaging -> New campaign, atau dari backend endpoint notifikasi.
5. Kirim ke token/topic dan pastikan:
   - Push muncul
   - Saat diklik app membuka layar notifikasi
   - Log delivery masuk ke notification_logs
