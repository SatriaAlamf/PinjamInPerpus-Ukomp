// Book Types
export interface Book {
  id: number
  title: string
  author: string
  publisher: string
  publication_year?: number
  publishYear?: number // backward compatibility
  isbn: string
  category?: string
  category_id?: number
  stock?: number
  borrowed?: number
  description: string
  cover?: string
  cover_image?: string
  total_copies?: number
  available_copies?: number
  shelf_location?: string
  created_at?: string
  createdAt?: string // backward compatibility
}

export type BookCategory = 'Fiksi' | 'Non-Fiksi' | 'Referensi' | 'Sains' | 'Sejarah' | 'Teknologi' | 'Sastra' | 'Pendidikan'

// Category Types
export interface Category {
  id: number
  name: string
  code?: string
  description: string
  icon?: string
  color?: string
  /** Gambar mosaic kategori untuk Beranda aplikasi (diunggah di sini). */
  cover_path?: string | null
  cover_url?: string | null
  /** Urutan tampil pada grid kategori Beranda. */
  sort_order?: number
  bookCount?: number
  books_count?: number
  created_at?: string
  createdAt?: string // backward compatibility
}

export interface CategoryFormData {
  name: string
  code?: string
  description: string
  icon?: string
  color?: string
  sort_order?: number
}

export interface BookFormData {
  title: string
  author: string
  publisher: string
  publication_year?: number
  publishYear?: number
  isbn: string
  category?: string
  category_id?: number
  stock?: number
  total_copies?: number
  description: string
  cover?: string
  cover_image?: string
  shelf_location?: string
}

// Member Types
export interface MembershipType {
  id: number
  name: string
  code: string
  description?: string | null
  max_books: number
  loan_duration_days: number
  max_renewals: number
  renewal_duration_days: number
  fine_per_day: number
  is_active: boolean
  members_count?: number
  applications_count?: number
  created_at?: string
  updated_at?: string
}

export interface MembershipApplication {
  id: number
  user_id: number
  membership_type_id: number
  full_name: string
  phone: string
  address: string
  identity_type: string
  identity_number?: string | null
  /** NIK 16 digit; hanya tersedia untuk pemegang izin / pemilik pengajuan. */
  nik?: string | null
  nik_masked?: string | null
  date_of_birth?: string | null
  gender?: string | null
  province_name?: string | null
  city_name?: string | null
  district_name?: string | null
  village_name?: string | null
  postal_code?: string | null
  identity_photo_path?: string | null
  identity_photo_url?: string | null
  status: 'pending' | 'under_review' | 'revision_required' | 'approved' | 'rejected'
  rejection_reason?: string | null
  revision_notes?: string | null
  reviewed_by?: number | null
  reviewed_at?: string | null
  user?: UserIdentity
  membership_type?: MembershipType
  reviewer?: { id: number; name: string }
  created_at?: string
  updated_at?: string
}

export interface Member {
  id: number
  user_id?: number
  name: string
  email: string
  phone: string
  address: string
  memberID?: string
  member_id?: string
  membership_type_id?: number
  membership_type?: MembershipType
  type?: MemberType | string
  member_type?: string
  status?: MemberStatus
  fines?: number
  total_fines?: number
  photo?: string
  identity_card?: string
  identity_card_url?: string | null
  /** NIK 16 digit. Nullable untuk anggota lama. */
  nik?: string | null
  /** NIK tersamar; dipakai saat staff tidak berhak melihat NIK penuh. */
  nik_masked?: string | null
  identity_type?: string | null
  identity_number?: string | null
  date_of_birth?: string | null
  gender?: string | null
  province_code?: string | null
  province_name?: string | null
  city_code?: string | null
  city_name?: string | null
  district_code?: string | null
  district_name?: string | null
  village_code?: string | null
  village_name?: string | null
  postal_code?: string | null
  identity_verified_at?: string | null
  identity_verified_by?: number | null
  identity_verification_method?: string | null
  identity_checked_type?: string | null
  membership_expires_at?: string | null
  /** Jenis nomor institusi: NIS / NIM. Null untuk Umum. */
  institutional_type?: 'NIS' | 'NIM' | 'NIP' | 'NIDN' | null
  /** Nomor NIS/NIM. Null untuk Umum. */
  institutional_number?: string | null
  /** NISN 10 digit. Wajib untuk Siswa (D-NIK-4). */
  nisn?: string | null
  /** Nama sekolah / universitas. Wajib untuk Siswa dan Mahasiswa. */
  institution_name?: string | null
  active_borrowings_count?: number
  created_at?: string
  createdAt?: string // backward compatibility
}

export type MemberType = 'Siswa' | 'Mahasiswa' | 'Umum'
export type MemberStatus = 'active' | 'blocked'

export interface MemberFormData {
  name: string
  email: string
  phone: string
  address: string
  type?: MemberType
  member_type?: string
  photo?: string
}

// Borrowing/Transaction Types
export interface Borrowing {
  id: number
  member_id?: number
  memberId?: number
  book_id?: number
  bookId?: number
  borrow_date?: string
  borrowDate?: string
  due_date?: string
  dueDate?: string
  return_date?: string | null
  returnDate?: string | null
  status?: BorrowingStatus
  fine?: number
  book_condition?: BookCondition
  bookCondition?: BookCondition
  book?: Book
  member?: Member
  extensions?: ExtensionRequest[]
  /** Eksemplar yang terikat pada pinjaman (arsitektur book copies). */
  book_copy?: { id: number; copy_code: string } | null
  book_copy_id?: number | null
  /** Kode eksemplar yang diminta anggota saat mengajukan dari mobile. */
  requested_copy_code?: string | null
  /** Batch checkout saat peminjaman dibuat dalam satu aksi. */
  loan_batch_id?: string | null
  /** Kanal transaksi: web_staff (meja), mobile (anggota), system. */
  source?: 'web_staff' | 'mobile' | 'system' | string | null
}

export type BorrowingStatus = 'active' | 'returned' | 'overdue' | 'borrowed'
export type BookCondition = 'good' | 'damaged' | 'lost'

// Staff/Auth Types
export interface Staff {
  id: number
  name: string
  email: string
  phone?: string
  photo?: string
  role?: string
  role_id?: number | null
  role_slug?: string | null
  status?: string
  must_change_password?: boolean
  last_login_at?: string | null
}

export interface UserIdentity {
  id: number
  name: string
  email: string
  phone?: string
  photo?: string
  role: 'admin' | 'petugas' | 'member' | 'guest' | 'tester' | string
  role_id?: number | null
  role_slug?: string | null
  status: 'active' | 'suspended' | 'blocked' | string
}

export interface AuthState {
  isAuthenticated: boolean
  staff: Staff | null
  user?: UserIdentity | null
}

// RBAC Types
export interface Permission {
  id: number
  slug: string
  name: string
  module: string
  is_admin_only?: boolean
}

export interface Role {
  id: number
  slug: string
  name: string
  description?: string | null
  is_system: boolean
  is_admin: boolean
  users_count?: number
  permissions_count?: number
  permissions?: Permission[]
}

export interface StaffAccess {
  role: Pick<Role, 'id' | 'slug' | 'name'> & { is_admin?: boolean } | null
  permissions: string[]
  is_super_admin: boolean
  must_change_password?: boolean
  status?: string
}

export interface StaffMember {
  id: number
  name: string
  email: string
  phone?: string | null
  photo?: string | null
  role: Pick<Role, 'id' | 'slug' | 'name'> | null
  status: 'active' | 'suspended' | string
  last_login_at?: string | null
  must_change_password: boolean
  created_at?: string
  created_by?: number | null
  profile?: { nip_nik?: string | null; department?: string | null } | null
}

// Settings Types
export interface SystemSettings {
  borrowDuration: number
  finePerDay: number
  maxBooksPerMember: number
  emailNotifications: boolean
  maintenanceMode: boolean
}

// Dashboard Stats
export interface DashboardStats {
  totalBooks: number
  activeMembers: number
  borrowedBooks: number
  totalFines: number
  booksChange: number
  membersChange: number
  borrowedChange: number
  finesChange: number
}

// Chart Data Types
export interface ChartDataPoint {
  label: string
  value: number
}

export interface BorrowingTrend {
  date: string
  borrowed: number
  returned: number
}

// Table Types
export interface TableColumn<T> {
  key: keyof T | string
  label: string
  sortable?: boolean
  width?: string
}

// Modal Types
export interface ModalProps {
  isOpen: boolean
  title: string
  size?: 'sm' | 'md' | 'lg' | 'xl'
}

// Toast Types
export type ToastType = 'success' | 'error' | 'warning' | 'info'

// QR Code Types
export interface QRData {
  type: 'book' | 'member'
  id: number
  identifier: string
}

// Pending Loan Request Types (from mobile QR scan)
export interface PendingLoanRequest {
  id: number
  member_id?: number
  memberId?: number
  book_id?: number
  bookId?: number
  request_date?: string
  requestDate?: string
  status: PendingLoanStatus
  notes?: string
}

export type PendingLoanStatus = 'pending' | 'confirmed' | 'rejected'

// Extension Request Types
export interface ExtensionRequest {
  id: number
  borrowing_id?: number
  borrowingId?: number
  member_id?: number
  memberId?: number
  book_id?: number
  bookId?: number
  request_date?: string
  requestDate?: string
  current_due_date?: string
  currentDueDate?: string
  requested_due_date?: string
  requestedDueDate?: string
  extension_days?: number
  extensionDays?: number
  requested_days?: number
  reason?: string
  status: ExtensionStatus
  processed_by?: number
  processedBy?: number
  processed_date?: string
  processedDate?: string
  created_at?: string
  borrowing?: Borrowing
}

export type ExtensionStatus = 'pending' | 'approved' | 'rejected'

// Pending Member Registration Types (from mobile app registration)
export interface PendingMemberRegistration {
  id: number
  name: string
  email: string
  phone: string
  address: string
  type?: MemberType
  member_type?: string
  photo?: string
  identity_card?: string
  identityCard?: string // KTP/KTM scan
  registration_date?: string
  registrationDate?: string
  status: PendingRegistrationStatus
  processed_by?: number
  processedBy?: number
  processed_date?: string
  processedDate?: string
  rejection_reason?: string
  rejectionReason?: string
}

export type PendingRegistrationStatus = 'pending' | 'approved' | 'rejected'

// Review Types (Book Reviews from Members)
export interface BookReview {
  id: number
  book_id?: number
  bookId?: number
  member_id?: number
  memberId?: number
  rating: number // 1-5 stars
  comment: string
  is_reported?: boolean
  isReported?: boolean
  report_reason?: string
  reportReason?: string
  reported_at?: string
  reportedAt?: string
  created_at?: string
  createdAt?: string
  likes_count?: number
  replies_count?: number
  book?: { id: number; title: string; author?: string; cover?: string }
  member?: { id: number; name: string; photo?: string }
}

export type ReviewFilterStatus = 'all' | 'reported' | 'normal'

// Review Reply Types (from Members)
export interface ReviewReply {
  id: number
  review_id: number
  member_id: number
  content: string
  is_hidden: boolean
  hidden_reason?: string | null
  created_at?: string
  updated_at?: string
  member?: { id: number; name: string; photo?: string }
  review?: {
    id: number
    rating: number
    comment: string
    book?: { id: number; title: string; cover?: string }
    member?: { id: number; name: string }
  }
}

export type ReplyFilterStatus = 'all' | 'visible' | 'hidden'

// Notification Types
export interface Notification {
  id: number
  member_id: number
  title: string
  message: string
  type: NotificationType
  is_read: boolean
  data?: Record<string, any> | null
  created_at?: string
  updated_at?: string
  member?: {
    id: number
    name: string
    email: string
    member_id?: string
  }
}

export type NotificationType =
  | 'due_reminder'
  | 'borrow_success'
  | 'return_success'
  | 'new_book'
  | 'promo'
  | 'system'
  | 'announcement'
  | 'extension_approved'
  | 'extension_rejected'
  | 'registration_approved'
  | 'registration_rejected'
  | 'general'
  | 'warning'
  | 'fine'
  | 'loan'

export interface NotificationStats {
  total: number
  unread: number
  today: number
  this_week: number
  by_type: Record<string, number>
}

export interface SendNotificationData {
  member_id: number
  title: string
  message: string
  type?: string
}

export interface BroadcastNotificationData {
  title: string
  message: string
  type?: string
}
