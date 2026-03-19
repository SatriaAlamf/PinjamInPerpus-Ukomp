# 🔧 Quick Reference - API Endpoints

> Referensi cepat untuk semua API endpoints yang akan dibuat

---

## Base URL
```
Development: http://localhost:8000/api
Production: https://api.pinjaminperpus.com/api
```

## Authentication Headers
```
Authorization: Bearer {token}
Content-Type: application/json
Accept: application/json
```

---

## 🔐 Authentication

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST | `/auth/login` | Login member (mobile) | No |
| POST | `/auth/register` | Register member (pending) | No |
| POST | `/auth/staff/login` | Login staff (web) | No |
| POST | `/auth/logout` | Logout | Yes |
| GET | `/auth/me` | Get current user | Yes |
| POST | `/auth/refresh` | Refresh token | Yes |
| POST | `/auth/change-password` | Change password | Yes |

---

## 📚 Books

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/books` | List books (paginated) | No |
| GET | `/books/{id}` | Get book detail | No |
| POST | `/books` | Create book | Staff |
| PUT | `/books/{id}` | Update book | Staff |
| DELETE | `/books/{id}` | Delete book | Admin |
| GET | `/books/{id}/qr-code` | Get book QR code | Staff |
| GET | `/books/popular` | Get popular books | No |
| GET | `/books/recommended` | Get recommended books | No |
| GET | `/books/new-arrivals` | Get new arrivals | No |
| GET | `/books/by-isbn/{isbn}` | Find book by ISBN | No |

### Query Parameters (GET /books)
- `search` - Search by title/author/isbn
- `category_id` - Filter by category
- `available_only` - Only available books (boolean)
- `sort_by` - Sort field (title, author, rating, created_at)
- `sort_order` - Sort direction (asc, desc)
- `per_page` - Items per page (default: 15)

---

## 📁 Categories

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/categories` | List categories | No |
| GET | `/categories/{id}` | Get category detail | No |
| POST | `/categories` | Create category | Admin |
| PUT | `/categories/{id}` | Update category | Admin |
| DELETE | `/categories/{id}` | Delete category | Admin |

---

## 👥 Members

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/members` | List members | Staff |
| GET | `/members/{id}` | Get member detail | Staff |
| POST | `/members` | Create member | Staff |
| PUT | `/members/{id}` | Update member | Staff |
| DELETE | `/members/{id}` | Delete member | Admin |
| POST | `/members/{id}/toggle-status` | Block/Unblock | Staff |
| GET | `/members/{id}/qr-code` | Get member QR | Staff |
| GET | `/members/{id}/borrowings` | Member borrowings | Staff |
| POST | `/members/{id}/pay-fines` | Pay fines | Staff |
| GET | `/members/by-code/{code}` | Find by member ID | Staff |

### Query Parameters (GET /members)
- `search` - Search by name/email/member_id
- `status` - Filter by status (active, blocked, pending)
- `member_type_id` - Filter by type
- `has_fines` - Only with fines (boolean)
- `per_page` - Items per page

---

## 📋 Member Types

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/member-types` | List member types | No |
| GET | `/member-types/{id}` | Get type detail | No |
| POST | `/member-types` | Create type | Admin |
| PUT | `/member-types/{id}` | Update type | Admin |
| DELETE | `/member-types/{id}` | Delete type | Admin |

---

## 📖 Borrowings (Staff)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/borrowings` | List borrowings | Staff |
| GET | `/borrowings/{id}` | Get borrowing detail | Staff |
| POST | `/borrowings` | Create borrowing | Staff |
| POST | `/borrowings/{id}/return` | Process return | Staff |
| POST | `/borrowings/{id}/extend` | Extend due date | Staff |
| GET | `/borrowings/active` | List active | Staff |
| GET | `/borrowings/overdue` | List overdue | Staff |
| GET | `/borrowings/statistics` | Get statistics | Staff |

### Query Parameters (GET /borrowings)
- `status` - Filter by status (active, returned, overdue)
- `member_id` - Filter by member
- `book_id` - Filter by book
- `date_from`, `date_to` - Date range
- `overdue_only` - Only overdue (boolean)
- `per_page` - Items per page

---

## 📱 Member Borrowings (Mobile)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/member/borrowings` | My borrowings | Member |
| GET | `/member/borrowings/active` | My active borrowings | Member |
| GET | `/member/borrowings/{id}` | My borrowing detail | Member |
| POST | `/member/borrowings/request` | Request borrow (QR) | Member |
| POST | `/member/borrowings/{id}/request-extension` | Request extension | Member |
| GET | `/member/borrowings/can-borrow` | Check can borrow | Member |

---

## 📝 Pending Loan Requests

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/pending-loans` | List pending | Staff |
| GET | `/pending-loans/{id}` | Get detail | Staff |
| POST | `/pending-loans/{id}/confirm` | Confirm/Approve | Staff |
| POST | `/pending-loans/{id}/reject` | Reject | Staff |
| GET | `/pending-loans/count` | Get count | Staff |

---

## ⏰ Extension Requests

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/extension-requests` | List requests | Staff |
| GET | `/extension-requests/{id}` | Get detail | Staff |
| POST | `/extension-requests/{id}/approve` | Approve | Staff |
| POST | `/extension-requests/{id}/reject` | Reject | Staff |
| GET | `/extension-requests/count` | Get count | Staff |

---

## 👤 Pending Registrations

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/pending-registrations` | List pending | Staff |
| GET | `/pending-registrations/{id}` | Get detail | Staff |
| POST | `/pending-registrations/{id}/approve` | Approve | Staff |
| POST | `/pending-registrations/{id}/reject` | Reject | Staff |
| GET | `/pending-registrations/count` | Get count | Staff |

---

## 🔔 Notifications (Member)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/member/notifications` | My notifications | Member |
| GET | `/member/notifications/unread-count` | Unread count | Member |
| POST | `/member/notifications/{id}/read` | Mark as read | Member |
| POST | `/member/notifications/read-all` | Mark all read | Member |
| DELETE | `/member/notifications/{id}` | Delete | Member |

---

## 🔔 Notifications (Staff)

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/staff/notifications` | Staff notifications | Staff |
| GET | `/staff/notifications/summary` | Notification summary | Staff |

---

## 📊 Dashboard & Statistics

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/dashboard/stats` | Main statistics | Staff |
| GET | `/dashboard/borrowing-trends` | Borrowing trends | Staff |
| GET | `/dashboard/category-distribution` | Category distribution | Staff |
| GET | `/dashboard/top-books` | Top borrowed books | Staff |
| GET | `/dashboard/top-members` | Most active members | Staff |
| GET | `/dashboard/recent-activities` | Recent activities | Staff |

---

## 📄 Reports

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/reports/borrowings` | Borrowings data | Staff |
| GET | `/reports/books` | Books data | Staff |
| GET | `/reports/members` | Members data | Staff |
| GET | `/reports/fines` | Fines data | Staff |
| GET | `/reports/export/{type}` | Export to file | Staff |

### Export Types
- `borrowings` - Borrowings report
- `books` - Books inventory
- `members` - Members list
- `fines` - Fines report

### Query Parameters
- `format` - Export format (excel, pdf)
- `date_from`, `date_to` - Date range (for borrowings/fines)

---

## ⚙️ Settings

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/settings` | Get all settings | Admin |
| PUT | `/settings` | Update settings | Admin |

---

## 🖼️ Banners

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/banners` | List active banners | No |
| GET | `/banners/{id}` | Get banner detail | Staff |
| POST | `/banners` | Create banner | Admin |
| PUT | `/banners/{id}` | Update banner | Admin |
| DELETE | `/banners/{id}` | Delete banner | Admin |

---

## ⭐ Reviews

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| GET | `/books/{id}/reviews` | Get book reviews | No |
| POST | `/books/{id}/reviews` | Create review | Member |
| PUT | `/reviews/{id}` | Update my review | Member |
| DELETE | `/reviews/{id}` | Delete my review | Member |

---

## 📱 QR Code

| Method | Endpoint | Description | Auth |
|--------|----------|-------------|------|
| POST | `/qr/decode` | Decode QR data | Yes |
| GET | `/books/{id}/qr-code/download` | Download book QR | Staff |
| GET | `/members/{id}/qr-code/download` | Download member QR | Staff |

---

## Standard Response Format

### Success Response
```json
{
  "success": true,
  "message": "Operation completed successfully",
  "data": { ... }
}
```

### Paginated Response
```json
{
  "success": true,
  "data": [ ... ],
  "meta": {
    "current_page": 1,
    "last_page": 10,
    "per_page": 15,
    "total": 150
  }
}
```

### Error Response
```json
{
  "success": false,
  "message": "Error description",
  "errors": {
    "field": ["Error message"]
  }
}
```

---

## HTTP Status Codes

| Code | Description |
|------|-------------|
| 200 | OK - Success |
| 201 | Created - Resource created |
| 204 | No Content - Success (no body) |
| 400 | Bad Request - Invalid input |
| 401 | Unauthorized - Not authenticated |
| 403 | Forbidden - Not authorized |
| 404 | Not Found - Resource not found |
| 422 | Unprocessable Entity - Validation error |
| 429 | Too Many Requests - Rate limited |
| 500 | Internal Server Error |

---

## Rate Limiting

```
Default: 60 requests per minute
Auth endpoints: 10 requests per minute
Export endpoints: 5 requests per minute
```
