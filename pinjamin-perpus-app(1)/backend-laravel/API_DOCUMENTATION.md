# PinjamIn Perpus - API Documentation

## Base URL
```
http://localhost:8000/api
```

## Authentication
API menggunakan Laravel Sanctum untuk autentikasi. Token dikirim melalui header:
```
Authorization: Bearer {token}
```

---

## 🔐 Authentication Endpoints

### Staff Authentication

#### Login Staff
```http
POST /api/staff/login
```
**Body:**
```json
{
    "email": "admin@pinjaminperpus.com",
    "password": "password123"
}
```
**Response:**
```json
{
    "success": true,
    "data": {
        "token": "1|abc123...",
        "user": {
            "id": 1,
            "name": "Admin",
            "email": "admin@pinjaminperpus.com",
            "role": "admin"
        }
    },
    "message": "Login berhasil"
}
```

#### Logout Staff
```http
POST /api/staff/logout
Authorization: Bearer {token}
```

#### Get Staff Profile
```http
GET /api/staff/profile
Authorization: Bearer {token}
```

---

### Member Authentication

#### Register Member
```http
POST /api/member/register
```
**Body:**
```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123",
    "phone": "08123456789",
    "address": "Jl. Contoh No. 1",
    "type": "Mahasiswa",
    "photo": "base64_or_url",
    "identity_card": "base64_or_url"
}
```
**Type Options:** `Siswa`, `Mahasiswa`, `Dosen`, `Umum`

#### Login Member
```http
POST /api/member/login
```
**Body:**
```json
{
    "email": "john@example.com",
    "password": "password123"
}
```

#### Logout Member
```http
POST /api/member/logout
Authorization: Bearer {token}
```

#### Get Profile
```http
GET /api/member/profile
Authorization: Bearer {token}
```

#### Update Profile
```http
PUT /api/member/profile
Authorization: Bearer {token}
```
**Body:**
```json
{
    "name": "John Updated",
    "phone": "08123456780",
    "address": "Alamat baru"
}
```

#### Change Password
```http
POST /api/member/change-password
Authorization: Bearer {token}
```
**Body:**
```json
{
    "current_password": "oldpass",
    "new_password": "newpass",
    "new_password_confirmation": "newpass"
}
```

---

## 📚 Books Endpoints

### List Books (Public)
```http
GET /api/books
```
**Query Parameters:**
- `search` - Search by title, author, ISBN
- `category_id` - Filter by category
- `available` - Filter available books only (true/false)
- `sort_by` - created_at, title, popularity
- `sort_order` - asc, desc
- `per_page` - Items per page (default: 15)

### Get Book Detail (Public)
```http
GET /api/books/{id}
```

### Get Popular Books (Public)
```http
GET /api/books/popular?limit=10
```

### Get New Arrivals (Public)
```http
GET /api/books/new-arrivals?limit=10
```

### Get Book Reviews (Public)
```http
GET /api/books/{id}/reviews
```

### Find Book by QR (Public)
```http
POST /api/books/find-by-qr
```
**Body:**
```json
{
    "qr_data": "{\"type\":\"book\",\"id\":1,\"isbn\":\"978-123...\"}"
}
```

### Create Book (Staff)
```http
POST /api/books
Authorization: Bearer {token}
```
**Body:**
```json
{
    "title": "Judul Buku",
    "author": "Nama Penulis",
    "publisher": "Penerbit",
    "isbn": "978-xxx-xxx",
    "category_id": 1,
    "year": 2024,
    "stock": 5,
    "description": "Deskripsi buku...",
    "cover": "url_cover",
    "pages": 200,
    "language": "Indonesia",
    "shelf_location": "A-01"
}
```

### Update Book (Staff)
```http
PUT /api/books/{id}
Authorization: Bearer {token}
```

### Delete Book (Staff)
```http
DELETE /api/books/{id}
Authorization: Bearer {token}
```

### Generate QR Code (Staff)
```http
GET /api/books/{id}/qr-code
Authorization: Bearer {token}
```

---

## 📁 Categories Endpoints

### List Categories (Public)
```http
GET /api/categories
```

### Get Category with Books (Public)
```http
GET /api/categories/{id}
```

### Get Books by Category (Public)
```http
GET /api/categories/{id}/books
```

### Create Category (Staff)
```http
POST /api/categories
Authorization: Bearer {token}
```
**Body:**
```json
{
    "name": "Nama Kategori",
    "description": "Deskripsi",
    "icon": "book",
    "color": "#FF5733"
}
```

### Update Category (Staff)
```http
PUT /api/categories/{id}
Authorization: Bearer {token}
```

### Delete Category (Staff)
```http
DELETE /api/categories/{id}
Authorization: Bearer {token}
```

---

## 👥 Members Management (Staff)

### List Members
```http
GET /api/members
Authorization: Bearer {token}
```
**Query Parameters:**
- `search` - Search by name, email, member_id
- `status` - active, pending, blocked
- `type` - Siswa, Mahasiswa, Dosen, Umum
- `has_fines` - true/false
- `per_page` - Items per page

### Get Pending Registrations
```http
GET /api/members/pending
Authorization: Bearer {token}
```

### Get Member Detail
```http
GET /api/members/{id}
Authorization: Bearer {token}
```

### Create Member
```http
POST /api/members
Authorization: Bearer {token}
```

### Update Member
```http
PUT /api/members/{id}
Authorization: Bearer {token}
```

### Delete Member
```http
DELETE /api/members/{id}
Authorization: Bearer {token}
```

### Approve Registration
```http
POST /api/members/{id}/approve
Authorization: Bearer {token}
```

### Reject Registration
```http
POST /api/members/{id}/reject
Authorization: Bearer {token}
```
**Body:**
```json
{
    "reason": "Alasan penolakan"
}
```

### Toggle Status (Active/Blocked)
```http
POST /api/members/{id}/toggle-status
Authorization: Bearer {token}
```
**Body:**
```json
{
    "status": "blocked",
    "reason": "Alasan pemblokiran"
}
```

### Pay Fines
```http
POST /api/members/{id}/pay-fines
Authorization: Bearer {token}
```
**Body:**
```json
{
    "amount": 5000
}
```

### Reset Password
```http
POST /api/members/{id}/reset-password
Authorization: Bearer {token}
```
**Body:**
```json
{
    "new_password": "newpassword123"
}
```

### Get Member Borrowings
```http
GET /api/members/{id}/borrowings
Authorization: Bearer {token}
```

---

## 📖 Borrowings Management (Staff)

### List Borrowings
```http
GET /api/borrowings
Authorization: Bearer {token}
```
**Query Parameters:**
- `search` - Search by member name/id or book title
- `status` - pending, active, overdue, returned, cancelled
- `member_id` - Filter by member
- `book_id` - Filter by book
- `from_date`, `to_date` - Date range
- `overdue` - true/false

### Get Active Borrowings
```http
GET /api/borrowings/active
Authorization: Bearer {token}
```

### Get Overdue Borrowings
```http
GET /api/borrowings/overdue
Authorization: Bearer {token}
```

### Get Borrowing Detail
```http
GET /api/borrowings/{id}
Authorization: Bearer {token}
```

### Create Borrowing
```http
POST /api/borrowings
Authorization: Bearer {token}
```
**Body:**
```json
{
    "member_id": 1,
    "book_id": 5,
    "notes": "Catatan opsional"
}
```

### Confirm Borrowing
```http
POST /api/borrowings/{id}/confirm
Authorization: Bearer {token}
```
**Body:**
```json
{
    "book_condition": "good"
}
```

### Reject Borrowing
```http
POST /api/borrowings/{id}/reject
Authorization: Bearer {token}
```
**Body:**
```json
{
    "reason": "Alasan penolakan"
}
```

### Return Book
```http
POST /api/borrowings/{id}/return
Authorization: Bearer {token}
```
**Body:**
```json
{
    "book_condition": "good"
}
```
**Condition Options:** `good`, `fair`, `poor`, `damaged`

### Scan QR for Borrowing
```http
POST /api/borrowings/scan-borrow
Authorization: Bearer {token}
```
**Body:**
```json
{
    "member_id": 1,
    "qr_data": "{\"id\":5,\"isbn\":\"978-xxx\"}"
}
```

### Scan QR for Return
```http
POST /api/borrowings/scan-return
Authorization: Bearer {token}
```
**Body:**
```json
{
    "qr_data": "{\"id\":5,\"isbn\":\"978-xxx\"}"
}
```

### Update Overdue Status
```http
POST /api/borrowings/update-overdue
Authorization: Bearer {token}
```

---

## 🔄 Extension Requests (Staff)

### List Extension Requests
```http
GET /api/extensions
Authorization: Bearer {token}
```

### Get Pending Extensions
```http
GET /api/extensions/pending
Authorization: Bearer {token}
```

### Get Extension Detail
```http
GET /api/extensions/{id}
Authorization: Bearer {token}
```

### Approve Extension
```http
POST /api/extensions/{id}/approve
Authorization: Bearer {token}
```
**Body (Optional):**
```json
{
    "new_due_date": "2024-02-15"
}
```

### Reject Extension
```http
POST /api/extensions/{id}/reject
Authorization: Bearer {token}
```
**Body:**
```json
{
    "reason": "Alasan penolakan"
}
```

### Get Extensions by Borrowing
```http
GET /api/extensions/borrowing/{borrowing_id}
Authorization: Bearer {token}
```

---

## ⭐ Reviews Management (Staff)

### List Reviews
```http
GET /api/reviews
Authorization: Bearer {token}
```

### Get Reported Reviews
```http
GET /api/reviews/reported
Authorization: Bearer {token}
```

### Delete Review
```http
DELETE /api/reviews/{id}
Authorization: Bearer {token}
```

### Unreport Review
```http
POST /api/reviews/{id}/unreport
Authorization: Bearer {token}
```

---

## 🔔 Notifications (Staff)

### Send Notification to Member
```http
POST /api/notifications/send
Authorization: Bearer {token}
```
**Body:**
```json
{
    "member_id": 1,
    "title": "Judul Notifikasi",
    "message": "Isi pesan notifikasi",
    "type": "general"
}
```
**Type Options:** `general`, `loan`, `return`, `fine`, `warning`

### Broadcast to All Members
```http
POST /api/notifications/broadcast
Authorization: Bearer {token}
```
**Body:**
```json
{
    "title": "Pengumuman",
    "message": "Pesan untuk semua anggota",
    "type": "general"
}
```

---

## 📊 Dashboard (Staff)

### Get Dashboard Stats
```http
GET /api/dashboard
Authorization: Bearer {token}
```
**Query Parameters:**
- `start_date` - Start date for period stats
- `end_date` - End date for period stats

### Get Borrowing Chart Data
```http
GET /api/dashboard/borrowing-chart?days=30
Authorization: Bearer {token}
```

### Get Popular Books
```http
GET /api/dashboard/popular-books?limit=10
Authorization: Bearer {token}
```

### Get Active Members
```http
GET /api/dashboard/active-members?limit=10
Authorization: Bearer {token}
```

### Get Category Distribution
```http
GET /api/dashboard/category-distribution
Authorization: Bearer {token}
```

### Get Member Type Distribution
```http
GET /api/dashboard/member-type-distribution
Authorization: Bearer {token}
```

### Get Upcoming Due
```http
GET /api/dashboard/upcoming-due?days=7
Authorization: Bearer {token}
```

### Get Fines Summary
```http
GET /api/dashboard/fines-summary
Authorization: Bearer {token}
```

---

## 📈 Reports (Staff)

### Borrowings Report
```http
GET /api/reports/borrowings
Authorization: Bearer {token}
```
**Query Parameters:**
- `start_date` - Required
- `end_date` - Required
- `status` - all, active, returned, overdue, cancelled
- `format` - json, csv

### Members Report
```http
GET /api/reports/members
Authorization: Bearer {token}
```
**Query Parameters:**
- `status` - all, active, pending, blocked
- `type` - all, Siswa, Mahasiswa, Dosen, Umum
- `format` - json, csv

### Books Report
```http
GET /api/reports/books
Authorization: Bearer {token}
```
**Query Parameters:**
- `category_id` - Filter by category
- `availability` - all, available, unavailable
- `format` - json, csv

### Fines Report
```http
GET /api/reports/fines
Authorization: Bearer {token}
```
**Query Parameters:**
- `start_date` - Required
- `end_date` - Required
- `format` - json, csv

### Overdue Report
```http
GET /api/reports/overdue
Authorization: Bearer {token}
```

---

## ⚙️ Settings (Staff)

### Get All Settings
```http
GET /api/settings
Authorization: Bearer {token}
```

### Get Setting by Key
```http
GET /api/settings/{key}
Authorization: Bearer {token}
```

### Update Setting
```http
PUT /api/settings/{key}
Authorization: Bearer {token}
```
**Body:**
```json
{
    "value": "new_value"
}
```

### Bulk Update Settings
```http
POST /api/settings/bulk
Authorization: Bearer {token}
```
**Body:**
```json
{
    "settings": [
        {"key": "fine_per_day", "value": "2000"},
        {"key": "max_extensions", "value": "3"}
    ]
}
```

### Reset to Default
```http
POST /api/settings/reset
Authorization: Bearer {token}
```

---

## 🖼️ Banners (Staff)

### List Banners
```http
GET /api/banners
Authorization: Bearer {token}
```

### Get Active Banners (Public)
```http
GET /api/banners/active
```

### Create Banner
```http
POST /api/banners
Authorization: Bearer {token}
```
**Body:**
```json
{
    "title": "Judul Banner",
    "subtitle": "Subjudul",
    "image": "url_gambar",
    "tag": "Promo",
    "link": "https://...",
    "is_active": true,
    "order": 1,
    "start_date": "2024-01-01",
    "end_date": "2024-12-31"
}
```

### Update Banner
```http
PUT /api/banners/{id}
Authorization: Bearer {token}
```

### Delete Banner
```http
DELETE /api/banners/{id}
Authorization: Bearer {token}
```

### Toggle Banner Active
```http
POST /api/banners/{id}/toggle-active
Authorization: Bearer {token}
```

### Reorder Banners
```http
POST /api/banners/reorder
Authorization: Bearer {token}
```
**Body:**
```json
{
    "orders": [
        {"id": 1, "order": 0},
        {"id": 2, "order": 1},
        {"id": 3, "order": 2}
    ]
}
```

---

## 📱 Mobile API Endpoints

### Home Screen Data
```http
GET /api/mobile/home
```
Returns banners, categories, popular books, new arrivals.

### Home with Member Stats (Authenticated)
```http
GET /api/mobile/home/authenticated
Authorization: Bearer {token}
```

### Library Info
```http
GET /api/mobile/library-info
```

### Borrowing Rules
```http
GET /api/mobile/borrowing-rules
Authorization: Bearer {token}
```

---

### Mobile Catalog

#### Get Categories
```http
GET /api/mobile/catalog/categories
```

#### Get Books by Category
```http
GET /api/mobile/catalog/categories/{category_id}/books
```

#### Search Books
```http
GET /api/mobile/catalog/search?q=keyword
```

#### Get Book Detail
```http
GET /api/mobile/catalog/books/{id}
```

#### Get Book Reviews
```http
GET /api/mobile/catalog/books/{id}/reviews
```

#### Find by QR
```http
POST /api/mobile/catalog/find-by-qr
```

#### Get Popular Books
```http
GET /api/mobile/catalog/popular
```

#### Get New Arrivals
```http
GET /api/mobile/catalog/new-arrivals
```

#### Get Recommendations (Authenticated)
```http
GET /api/mobile/catalog/recommendations
Authorization: Bearer {token}
```

---

### Mobile Borrowings

#### List My Borrowings
```http
GET /api/mobile/borrowings
Authorization: Bearer {token}
```

#### Get Active Borrowings
```http
GET /api/mobile/borrowings/active
Authorization: Bearer {token}
```

#### Get Borrowing History
```http
GET /api/mobile/borrowings/history
Authorization: Bearer {token}
```

#### Get Borrowing Statistics
```http
GET /api/mobile/borrowings/statistics
Authorization: Bearer {token}
```

#### Get Borrowing Detail
```http
GET /api/mobile/borrowings/{id}
Authorization: Bearer {token}
```

#### Request Borrow (QR Scan)
```http
POST /api/mobile/borrowings/request
Authorization: Bearer {token}
```
**Body:**
```json
{
    "book_id": 5
}
```

#### Request Extension
```http
POST /api/mobile/borrowings/{id}/extend
Authorization: Bearer {token}
```
**Body:**
```json
{
    "reason": "Alasan perpanjangan"
}
```

#### Get Extension Requests
```http
GET /api/mobile/borrowings/{id}/extensions
Authorization: Bearer {token}
```

---

### Mobile Reviews

#### Create Review
```http
POST /api/mobile/reviews
Authorization: Bearer {token}
```
**Body:**
```json
{
    "book_id": 5,
    "rating": 5,
    "comment": "Buku yang sangat bagus!"
}
```

#### Update Review
```http
PUT /api/mobile/reviews/{id}
Authorization: Bearer {token}
```

#### Delete Review
```http
DELETE /api/mobile/reviews/{id}
Authorization: Bearer {token}
```

#### Report Review
```http
POST /api/mobile/reviews/{id}/report
Authorization: Bearer {token}
```
**Body:**
```json
{
    "reason": "Alasan pelaporan"
}
```

#### Get My Review for Book
```http
GET /api/mobile/reviews/book/{book_id}/my-review
Authorization: Bearer {token}
```

---

### Mobile Notifications

#### List My Notifications
```http
GET /api/mobile/notifications
Authorization: Bearer {token}
```
**Query Parameters:**
- `is_read` - true/false
- `type` - general, loan, return, fine, warning

#### Get Unread Count
```http
GET /api/mobile/notifications/unread-count
Authorization: Bearer {token}
```

#### Mark as Read
```http
POST /api/mobile/notifications/{id}/read
Authorization: Bearer {token}
```

#### Mark All as Read
```http
POST /api/mobile/notifications/read-all
Authorization: Bearer {token}
```

#### Delete Notification
```http
DELETE /api/mobile/notifications/{id}
Authorization: Bearer {token}
```

#### Clear Read Notifications
```http
DELETE /api/mobile/notifications/clear-read
Authorization: Bearer {token}
```

---

## 🏥 Health Check

```http
GET /api/health
```
**Response:**
```json
{
    "status": "ok",
    "timestamp": "2024-01-15T10:30:00.000000Z",
    "version": "1.0.0"
}
```

---

## Response Format

### Success Response
```json
{
    "success": true,
    "data": {...},
    "message": "Operation successful"
}
```

### Error Response
```json
{
    "success": false,
    "error": "Error message",
    "message": "Error description"
}
```

### Paginated Response
```json
{
    "success": true,
    "data": [...],
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 100,
        "last_page": 7
    }
}
```

### Validation Error Response
```json
{
    "success": false,
    "error": "Validation failed",
    "errors": {
        "field_name": ["Error message"]
    }
}
```

---

## Member Types & Limits

| Type | Max Books | Borrow Duration | Fine/Day |
|------|-----------|-----------------|----------|
| Siswa | 2 | 7 days | Rp 1.000 |
| Mahasiswa | 3 | 14 days | Rp 1.000 |
| Dosen | 5 | 30 days | Rp 1.000 |
| Umum | 2 | 7 days | Rp 1.000 |

---

## Test Accounts

### Staff
- Email: `admin@pinjaminperpus.com`
- Password: `password123`
- Role: Admin

- Email: `staff1@pinjaminperpus.com`
- Password: `password123`
- Role: Staff

### Members
- Email: `member1@example.com` - `member30@example.com`
- Password: `password123`
