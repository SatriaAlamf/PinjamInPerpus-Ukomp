# PinjamIn Perpus - Backend Laravel

Backend API untuk sistem manajemen perpustakaan PinjamIn Perpus.

## Requirements

- PHP >= 8.2
- Composer
- MySQL >= 8.0
- Laravel 11.x

## Installation

1. **Clone repository dan masuk ke folder backend**
```bash
cd backend-laravel
```

2. **Install dependencies**
```bash
composer install
```

3. **Copy environment file**
```bash
cp .env.example .env
```

4. **Generate application key**
```bash
php artisan key:generate
```

5. **Configure database di `.env`**
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pinjaminperpus
DB_USERNAME=root
DB_PASSWORD=
```

6. **Create database**
```sql
CREATE DATABASE pinjaminperpus;
```

7. **Run migrations**
```bash
php artisan migrate
```

8. **Run seeders (untuk data dummy)**
```bash
php artisan db:seed
```

9. **Start development server**
```bash
php artisan serve
```

Server akan berjalan di `http://localhost:8000`

## Database Schema

### Tables
- `users` - Staff/Admin accounts
- `members` - Library members
- `categories` - Book categories
- `books` - Book inventory
- `borrowings` - Loan transactions
- `extension_requests` - Loan extension requests
- `book_reviews` - Book reviews from members
- `notifications` - Member notifications
- `banners` - Home screen banners
- `settings` - Application settings

## API Documentation

Lihat file `API_DOCUMENTATION.md` untuk dokumentasi lengkap API endpoints.

### Quick Start

**Staff Login:**
```bash
curl -X POST http://localhost:8000/api/staff/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@pinjaminperpus.com","password":"password123"}'
```

**Member Login:**
```bash
curl -X POST http://localhost:8000/api/member/login \
  -H "Content-Type: application/json" \
  -d '{"email":"member1@example.com","password":"password123"}'
```

## Test Accounts

### Staff
| Email | Password | Role |
|-------|----------|------|
| admin@pinjaminperpus.com | password123 | Admin |
| staff1@pinjaminperpus.com | password123 | Staff |
| staff2@pinjaminperpus.com | password123 | Staff |

### Members
| Email | Password | Type | Status |
|-------|----------|------|--------|
| member1@example.com | password123 | Mahasiswa | Active |
| member2@example.com | password123 | Siswa | Active |
| ... | ... | ... | ... |

## Member Types & Limits

| Type | Max Books | Borrow Duration |
|------|-----------|-----------------|
| Siswa | 2 | 7 days |
| Mahasiswa | 3 | 14 days |
| Dosen | 5 | 30 days |
| Umum | 2 | 7 days |

## Artisan Commands

```bash
# Run migrations
php artisan migrate

# Fresh migration with seeding
php artisan migrate:fresh --seed

# Clear all caches
php artisan optimize:clear

# List all routes
php artisan route:list

# Run tests
php artisan test
```

## Project Structure

```
app/
├── Http/
│   └── Controllers/
│       └── Api/
│           ├── AuthController.php
│           ├── MemberAuthController.php
│           ├── CategoryController.php
│           ├── BookController.php
│           ├── MemberController.php
│           ├── BorrowingController.php
│           ├── ExtensionRequestController.php
│           ├── ReviewController.php
│           ├── NotificationController.php
│           ├── DashboardController.php
│           ├── ReportController.php
│           ├── SettingController.php
│           ├── BannerController.php
│           └── Mobile/
│               ├── HomeController.php
│               ├── BorrowingController.php
│               └── CatalogController.php
├── Models/
│   ├── User.php
│   ├── Member.php
│   ├── Category.php
│   ├── Book.php
│   ├── Borrowing.php
│   ├── ExtensionRequest.php
│   ├── BookReview.php
│   ├── Notification.php
│   ├── Banner.php
│   └── Setting.php
└── Traits/
    └── ApiResponse.php

database/
├── migrations/
└── seeders/
    ├── DatabaseSeeder.php
    ├── UserSeeder.php
    ├── MemberSeeder.php
    ├── CategorySeeder.php
    ├── BookSeeder.php
    ├── BorrowingSeeder.php
    ├── ExtensionRequestSeeder.php
    ├── BookReviewSeeder.php
    ├── NotificationSeeder.php
    ├── BannerSeeder.php
    └── SettingSeeder.php

routes/
└── api.php
```

## License

MIT License
