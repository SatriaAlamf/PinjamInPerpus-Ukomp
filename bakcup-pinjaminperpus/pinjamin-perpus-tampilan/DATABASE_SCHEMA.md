# 📐 Database Schema - PinjamIn Perpus

> Dokumentasi struktur database untuk sistem perpustakaan

---

## Entity Relationship Diagram (ERD)

```
┌─────────────────┐       ┌─────────────────┐
│     users       │       │   categories    │
├─────────────────┤       ├─────────────────┤
│ id (PK)         │       │ id (PK)         │
│ name            │       │ name            │
│ email           │       │ icon            │
│ password        │       │ description     │
│ email_verified  │       │ timestamps      │
│ timestamps      │       └────────┬────────┘
└───────┬─────────┘                │
        │                          │
        │ 1:1                      │ 1:N
        ▼                          ▼
┌─────────────────┐       ┌─────────────────┐
│     staff       │       │     books       │
├─────────────────┤       ├─────────────────┤
│ id (PK)         │       │ id (PK)         │
│ user_id (FK)    │───────│ category_id(FK) │
│ name            │       │ title           │
│ phone           │       │ author          │
│ photo_url       │       │ publisher       │
│ role            │       │ publish_year    │
│ timestamps      │       │ isbn            │
└─────────────────┘       │ total_stock     │
                          │ available_stock │
┌─────────────────┐       │ description     │
│  member_types   │       │ cover_url       │
├─────────────────┤       │ rating          │
│ id (PK)         │       │ review_count    │
│ name            │       │ qr_code         │
│ max_books       │       │ timestamps      │
│ borrow_duration │       └────────┬────────┘
│ timestamps      │                │
└───────┬─────────┘                │
        │                          │
        │ 1:N                      │
        ▼                          │
┌─────────────────┐                │
│    members      │                │
├─────────────────┤                │
│ id (PK)         │                │
│ user_id (FK)    │◄───────────────┘
│ member_type_id  │                │
│ member_id_code  │                │
│ name            │                │ N:N
│ email           │                │ (via borrowings)
│ phone           │                │
│ address         │                │
│ status          │                │
│ photo_url       │                │
│ total_borrowed  │       ┌────────┴────────┐
│ current_borrowed│       │   borrowings    │
│ total_fines     │       ├─────────────────┤
│ reading_points  │       │ id (PK)         │
│ timestamps      │──────►│ member_id (FK)  │
└─────────────────┘       │ book_id (FK)    │
                          │ borrow_date     │
                          │ due_date        │
                          │ return_date     │
                          │ status          │
                          │ book_condition  │
                          │ fine_amount     │
                          │ processed_by    │
                          │ timestamps      │
                          └─────────────────┘
```

---

## Table Definitions

### 1. users
```sql
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    email_verified_at TIMESTAMP NULL,
    password VARCHAR(255) NOT NULL,
    remember_token VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

### 2. categories
```sql
CREATE TABLE categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    icon VARCHAR(50) NULL COMMENT 'Material icon name',
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

**Sample Data:**
| id | name | icon |
|----|------|------|
| 1 | Fiksi | menu_book |
| 2 | Non-Fiksi | article |
| 3 | Sains | science |
| 4 | Sejarah | history_edu |
| 5 | Teknologi | computer |
| 6 | Sastra | auto_stories |
| 7 | Pendidikan | school |
| 8 | Biografi | person |
| 9 | Bisnis | trending_up |
| 10 | Self-Help | psychology |

### 3. books
```sql
CREATE TABLE books (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255) NOT NULL,
    publisher VARCHAR(255) NOT NULL,
    publish_year YEAR NOT NULL,
    isbn VARCHAR(20) NOT NULL UNIQUE,
    category_id BIGINT UNSIGNED NOT NULL,
    total_stock INT UNSIGNED NOT NULL DEFAULT 1,
    available_stock INT UNSIGNED NOT NULL DEFAULT 1,
    description TEXT NULL,
    cover_url VARCHAR(500) NULL,
    pages INT UNSIGNED NULL,
    language VARCHAR(50) NOT NULL DEFAULT 'Indonesia',
    rating DECIMAL(2,1) NOT NULL DEFAULT 0.0,
    review_count INT UNSIGNED NOT NULL DEFAULT 0,
    qr_code VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    INDEX idx_books_category (category_id),
    INDEX idx_books_isbn (isbn),
    FULLTEXT INDEX idx_books_search (title, author)
);
```

### 4. member_types
```sql
CREATE TABLE member_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    max_books TINYINT UNSIGNED NOT NULL DEFAULT 2,
    borrow_duration_days TINYINT UNSIGNED NOT NULL DEFAULT 7,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

**Sample Data:**
| id | name | max_books | borrow_duration_days |
|----|------|-----------|---------------------|
| 1 | Siswa | 2 | 7 |
| 2 | Mahasiswa | 3 | 14 |
| 3 | Dosen | 5 | 30 |
| 4 | Umum | 2 | 7 |

### 5. members
```sql
CREATE TABLE members (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    member_type_id BIGINT UNSIGNED NOT NULL,
    member_id_code VARCHAR(10) NOT NULL UNIQUE COMMENT 'Format: M001, M002',
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    address TEXT NOT NULL,
    status ENUM('active', 'blocked', 'pending') NOT NULL DEFAULT 'pending',
    photo_url VARCHAR(500) NULL,
    identity_card_url VARCHAR(500) NULL COMMENT 'KTP/KTM scan',
    total_borrowed INT UNSIGNED NOT NULL DEFAULT 0,
    current_borrowed TINYINT UNSIGNED NOT NULL DEFAULT 0,
    total_fines DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    reading_points INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (member_type_id) REFERENCES member_types(id) ON DELETE RESTRICT,
    INDEX idx_members_status (status),
    INDEX idx_members_member_id_code (member_id_code)
);
```

### 6. staff
```sql
CREATE TABLE staff (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NULL,
    photo_url VARCHAR(500) NULL,
    role ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_staff_role (role)
);
```

### 7. borrowings
```sql
CREATE TABLE borrowings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    book_id BIGINT UNSIGNED NOT NULL,
    borrow_date DATE NOT NULL,
    due_date DATE NOT NULL,
    return_date DATE NULL,
    status ENUM('active', 'returned', 'overdue') NOT NULL DEFAULT 'active',
    book_condition ENUM('good', 'damaged', 'lost') NOT NULL DEFAULT 'good',
    fine_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    processed_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE RESTRICT,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE RESTRICT,
    FOREIGN KEY (processed_by) REFERENCES staff(id) ON DELETE SET NULL,
    INDEX idx_borrowings_status (status),
    INDEX idx_borrowings_member (member_id),
    INDEX idx_borrowings_book (book_id),
    INDEX idx_borrowings_due_date (due_date)
);
```

### 8. pending_loan_requests
```sql
CREATE TABLE pending_loan_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NOT NULL,
    book_id BIGINT UNSIGNED NOT NULL,
    request_date DATETIME NOT NULL,
    status ENUM('pending', 'confirmed', 'rejected') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    processed_by BIGINT UNSIGNED NULL,
    processed_at DATETIME NULL,
    rejection_reason TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    FOREIGN KEY (processed_by) REFERENCES staff(id) ON DELETE SET NULL,
    INDEX idx_pending_loans_status (status)
);
```

### 9. extension_requests
```sql
CREATE TABLE extension_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    borrowing_id BIGINT UNSIGNED NOT NULL,
    member_id BIGINT UNSIGNED NOT NULL,
    book_id BIGINT UNSIGNED NOT NULL,
    request_date DATETIME NOT NULL,
    current_due_date DATE NOT NULL,
    requested_due_date DATE NOT NULL,
    extension_days TINYINT UNSIGNED NOT NULL,
    reason TEXT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    processed_by BIGINT UNSIGNED NULL,
    processed_at DATETIME NULL,
    rejection_reason TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (borrowing_id) REFERENCES borrowings(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    FOREIGN KEY (processed_by) REFERENCES staff(id) ON DELETE SET NULL,
    INDEX idx_extension_requests_status (status)
);
```

### 10. pending_member_registrations
```sql
CREATE TABLE pending_member_registrations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    address TEXT NOT NULL,
    member_type_id BIGINT UNSIGNED NOT NULL,
    photo_url VARCHAR(500) NULL,
    identity_card_url VARCHAR(500) NULL,
    registration_date DATETIME NOT NULL,
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    processed_by BIGINT UNSIGNED NULL,
    processed_at DATETIME NULL,
    rejection_reason TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (member_type_id) REFERENCES member_types(id) ON DELETE RESTRICT,
    FOREIGN KEY (processed_by) REFERENCES staff(id) ON DELETE SET NULL,
    INDEX idx_pending_registrations_status (status)
);
```

### 11. reviews
```sql
CREATE TABLE reviews (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id BIGINT UNSIGNED NOT NULL,
    member_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment TEXT NULL,
    likes INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    UNIQUE KEY uk_reviews_book_member (book_id, member_id),
    INDEX idx_reviews_book (book_id)
);
```

### 12. notifications
```sql
CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    member_id BIGINT UNSIGNED NULL,
    staff_id BIGINT UNSIGNED NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM(
        'due_reminder',
        'borrow_success',
        'return_success',
        'new_book',
        'promo',
        'system',
        'loan_request',
        'extension_request',
        'registration'
    ) NOT NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    related_book_id BIGINT UNSIGNED NULL,
    related_borrowing_id BIGINT UNSIGNED NULL,
    action_url VARCHAR(500) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE,
    FOREIGN KEY (related_book_id) REFERENCES books(id) ON DELETE SET NULL,
    FOREIGN KEY (related_borrowing_id) REFERENCES borrowings(id) ON DELETE SET NULL,
    INDEX idx_notifications_member (member_id),
    INDEX idx_notifications_staff (staff_id),
    INDEX idx_notifications_is_read (is_read)
);
```

### 13. system_settings
```sql
CREATE TABLE system_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `key` VARCHAR(100) NOT NULL UNIQUE,
    value TEXT NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

**Default Settings:**
| key | value | description |
|-----|-------|-------------|
| borrow_duration_default | 7 | Default borrow days |
| fine_per_day | 1000 | Fine per day (IDR) |
| fine_damaged_book | 10000 | Fine for damaged book |
| fine_lost_book | 50000 | Fine for lost book |
| max_extension_days | 7 | Max extension days |
| max_extension_times | 2 | Max extension times |
| email_notifications | true | Enable email notifications |
| maintenance_mode | false | Maintenance mode |

### 14. banners
```sql
CREATE TABLE banners (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    subtitle VARCHAR(255) NULL,
    image_url VARCHAR(500) NOT NULL,
    tag VARCHAR(50) NULL,
    tag_color VARCHAR(20) NOT NULL DEFAULT 'primary',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    `order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    link_url VARCHAR(500) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    INDEX idx_banners_active (is_active)
);
```

---

## Relationships Summary

| From Table | To Table | Type | Description |
|------------|----------|------|-------------|
| books | categories | N:1 | Book belongs to category |
| members | users | 1:1 | Member has user account |
| members | member_types | N:1 | Member has type |
| staff | users | 1:1 | Staff has user account |
| borrowings | members | N:1 | Borrowing belongs to member |
| borrowings | books | N:1 | Borrowing for a book |
| borrowings | staff | N:1 | Processed by staff |
| pending_loan_requests | members | N:1 | Request from member |
| pending_loan_requests | books | N:1 | Request for book |
| extension_requests | borrowings | N:1 | Extension for borrowing |
| reviews | books | N:1 | Review for book |
| reviews | members | N:1 | Review by member |
| notifications | members | N:1 | Notification for member |
| notifications | staff | N:1 | Notification for staff |

---

## Indexes Strategy

### Primary Indexes
- All tables have `id` as primary key

### Frequently Queried
- `books.category_id` - Category filter
- `books.isbn` - QR scan lookup
- `members.status` - Status filter
- `members.member_id_code` - QR scan lookup
- `borrowings.status` - Status filter
- `borrowings.member_id` - Member history
- `borrowings.due_date` - Overdue check
- `notifications.is_read` - Unread count

### Full-Text Search
- `books (title, author)` - Book search

---

## Migration Order

```
1. categories
2. member_types
3. books (depends on categories)
4. users (if not exists)
5. staff (depends on users)
6. members (depends on users, member_types)
7. borrowings (depends on members, books, staff)
8. pending_loan_requests (depends on members, books, staff)
9. extension_requests (depends on borrowings, members, books, staff)
10. pending_member_registrations (depends on member_types, staff)
11. reviews (depends on books, members)
12. notifications (depends on members, staff, books, borrowings)
13. system_settings
14. banners
```
