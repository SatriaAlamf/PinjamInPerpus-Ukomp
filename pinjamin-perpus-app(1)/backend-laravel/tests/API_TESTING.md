# API Testing Guide - PinjamIn Perpus

## Quick Start

### 1. Jalankan Server Laravel
```bash
cd backend-laravel
php artisan serve
```

### 2. Jalankan Test API

#### Menggunakan Artisan Command (Recommended)
```bash
# Test semua endpoint
php artisan api:test

# Test section tertentu
php artisan api:test --section=auth      # Test authentication only
php artisan api:test --section=public    # Test public endpoints
php artisan api:test --section=staff     # Test staff endpoints
php artisan api:test --section=mobile    # Test mobile endpoints
```

#### Menggunakan PowerShell (Windows)
```powershell
# Pastikan di folder backend-laravel
powershell -ExecutionPolicy Bypass -File tests/api_test.ps1
```

#### Menggunakan Bash (Linux/Mac)
```bash
chmod +x tests/api_test.sh
./tests/api_test.sh
```

---

## Test Accounts

### Staff/Admin Login
```json
{
    "email": "admin@perpus.com",
    "password": "password123"
}
```

### Member Login (Mobile)
```json
{
    "email": "mahasiswa@test.com",
    "password": "password123"
}
```

### Other Member Accounts
| Email | Type | Status |
|-------|------|--------|
| mahasiswa@test.com | Mahasiswa | Active |
| dosen@test.com | Dosen | Active |
| siswa@test.com | Siswa | Active |
| umum@test.com | Umum | Active |
| dewi@test.com | Mahasiswa | Active (with fines) |
| blocked@test.com | Mahasiswa | Blocked |
| pending1@test.com | Mahasiswa | Pending |
| pending2@test.com | Siswa | Pending |

---

## API Endpoints Summary

### Public Endpoints (No Auth)
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | /api/health | Health check |
| GET | /api/categories | Get all categories |
| GET | /api/books | Get all books |
| GET | /api/books/popular | Get popular books |
| GET | /api/books/new-arrivals | Get new books |
| GET | /api/library-info | Get library info |
| GET | /api/banners/active | Get active banners |

### Staff Authentication
| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | /api/staff/login | Staff login |
| POST | /api/staff/logout | Staff logout |
| GET | /api/staff/profile | Get staff profile |

### Member Authentication
| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | /api/member/register | Register new member |
| POST | /api/member/login | Member login |
| POST | /api/member/logout | Member logout |
| GET | /api/member/profile | Get member profile |
| PUT | /api/member/profile | Update member profile |
| POST | /api/member/change-password | Change password |

### Staff Protected Routes
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | /api/dashboard | Dashboard stats |
| GET | /api/members | Get all members |
| GET | /api/borrowings | Get all borrowings |
| GET | /api/extensions | Get extension requests |
| GET | /api/reviews | Get all reviews |
| GET | /api/reports/* | Various reports |

### Mobile Routes
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | /api/mobile/home | Mobile home data |
| GET | /api/mobile/catalog/* | Catalog endpoints |
| GET | /api/mobile/borrowings | Member borrowings |
| GET | /api/mobile/notifications | Member notifications |

---

## Sample API Calls

### Login Staff
```bash
curl -X POST http://127.0.0.1:8000/api/staff/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@perpus.com","password":"password123"}'
```

### Get Books with Auth
```bash
curl http://127.0.0.1:8000/api/books \
  -H "Accept: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### Create Book (Staff)
```bash
curl -X POST http://127.0.0.1:8000/api/books \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -d '{
    "title": "New Book",
    "author": "Author Name",
    "publisher": "Publisher",
    "publish_year": 2024,
    "isbn": "1234567890123",
    "category_id": 1,
    "stock": 5,
    "pages": 200,
    "description": "Book description"
  }'
```

---

## Seeded Data Summary

| Entity | Count | Notes |
|--------|-------|-------|
| Users (Staff) | 3 | 1 admin, 2 staff |
| Members | 8 | 5 active, 1 blocked, 2 pending |
| Categories | 8 | Various book categories |
| Books | 10 | With covers and descriptions |
| Borrowings | 6 | 2 active, 1 overdue, 3 returned |
| Extension Requests | 2 | 1 pending, 1 approved |
| Reviews | 5 | 4 normal, 1 reported |
| Notifications | 4 | Mixed read/unread |
| Banners | 3 | Active banners |
| Settings | 10+ | Library configurations |

---

## Troubleshooting

### Connection Refused
- Pastikan Laravel server sudah berjalan: `php artisan serve`
- Check port 8000 tidak digunakan aplikasi lain

### 401 Unauthorized
- Token mungkin expired, login ulang
- Pastikan menggunakan endpoint yang benar (staff vs member)

### 500 Internal Server Error
- Check Laravel logs: `storage/logs/laravel.log`
- Pastikan database sudah di-migrate dan seed

### Database Empty
```bash
php artisan migrate:fresh --seed
```
