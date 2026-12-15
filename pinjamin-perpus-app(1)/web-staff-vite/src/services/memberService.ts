import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { Member } from '@/types'

/** Satu baris riwayat perubahan/verifikasi anggota (R22). */
export interface MemberAuditLogEntry {
  id: number
  action: string
  channel?: string | null
  actor_type: string
  actor_name?: string | null
  notes?: string | null
  changed_fields?: string[]
  created_at?: string | null
}

export interface LookupUserResponse {
  found: boolean
  can_link: boolean
  reason?: string | null
  user?: {
    id: number
    name: string
    email: string
    phone?: string | null
    role: string
    status: string
  }
}

export interface MemberFilters {
  search?: string
  type?: string
  status?: string
  page?: number
  per_page?: number
}

export interface MemberFormData {
  name: string
  email?: string | null
  password?: string
  phone?: string
  address?: string
  membership_type_id?: number
  type?: 'Siswa' | 'Mahasiswa' | 'Umum' | string
  status?: 'active' | 'blocked' | 'pending' | 'expired'
  photo?: string
  identity_card?: string
  membership_expired_at?: string
  /** NIK 16 digit. Wajib hanya untuk dokumen KTP/KIA (D-NIK-6). */
  nik?: string | null
  /** Jenis dokumen identitas yang diperiksa petugas. */
  identity_type?: string | null
  /** Nomor pada dokumen (NIS/NIM untuk KTM, nomor SIM, dll). */
  identity_number?: string | null
  /** Tanggal lahir (YYYY-MM-DD). */
  date_of_birth?: string | null
  /** L / P. */
  gender?: string | null
  /** Alamat wilayah (kode BPS wilayah.id) + kode pos. */
  province_code?: string | null
  province_name?: string | null
  city_code?: string | null
  city_name?: string | null
  district_code?: string | null
  district_name?: string | null
  village_code?: string | null
  village_name?: string | null
  postal_code?: string | null
  /** Jenis nomor institusi: NIS / NIM. */
  institutional_type?: 'NIS' | 'NIM' | 'NIP' | 'NIDN' | null
  /** Nomor NIS/NIM. Wajib untuk Siswa/Mahasiswa, kosong untuk Umum. */
  institutional_number?: string | null
  /** NISN 10 digit. Wajib untuk Siswa (D-NIK-4). */
  nisn?: string | null
  /** Nama sekolah / universitas. Wajib untuk Siswa dan Mahasiswa. */
  institution_name?: string | null
  /**
   * false = daftarkan anggota tanpa akun login (user_id null).
   * Petugas tetap bisa melayani peminjaman di meja.
   */
  create_account?: boolean
  /**
   * true = pemohon sudah punya akun (pernah login dengan email);
   * Member ditautkan ke User existing tanpa membuat akun baru.
   * Email wajib, password diabaikan.
   */
  use_existing_account?: boolean
}

/**
 * Pemetaan tipe anggota -> jenis nomor institusi (D-NIK-1).
 *
 * Satu-satunya sumber di frontend; backend menegakkan aturan yang sama.
 * Kategori Dosen sudah dihapus dari pendaftaran (D-NIK-5).
 */
export const institutionalTypeFor = (memberType?: string | null): 'NIS' | 'NIM' | 'NIP' | 'NIDN' | null => {
  switch (memberType) {
    case 'Siswa':
      return 'NIS'
    case 'Mahasiswa':
      return 'NIM'
    case 'Dosen':
      // Kategori ini sudah dihapus (D-NIK-5). Pemetaan dipertahankan hanya
      // agar baris lama masih terbaca dan bisa diperbaiki tanpa kehilangan NIP.
      return 'NIP'
    default:
      return null
  }
}

/**
 * Apakah tipe anggota wajib mengisi NISN (D-NIK-4).
 */
export const requiresNisn = (memberType?: string | null): boolean => memberType === 'Siswa'

/**
 * Apakah tipe anggota wajib mengisi nama sekolah/universitas.
 */
export const requiresInstitutionName = (memberType?: string | null): boolean =>
  memberType === 'Siswa' || memberType === 'Mahasiswa'

/**
 * Label kolom institusi sesuai tipe anggota.
 */
export const institutionNameLabel = (memberType?: string | null): string => {
  switch (memberType) {
    case 'Siswa':
      return 'Nama Sekolah'
    case 'Mahasiswa':
      return 'Nama Universitas'
    default:
      return 'Nama Institusi'
  }
}


/**
 * Ringkasan anggota untuk meja layanan.
 * Bentuknya sengaja ramping: hanya yang dibaca petugas saat melayani.
 */
export interface MemberSearchResult {
  id: number
  member_id: string | null
  name: string
  phone: string | null
  email: string | null
  status: string
  type: string | null
  membership_type: string | null
  nik: string | null
  institutional_type: string | null
  institutional_number: string | null
  nisn: string | null
  institution_name: string | null
  has_account: boolean
  blocked_by_fine: boolean
  outstanding_fines: number
  active_loans: number
  has_overdue: boolean
}

export interface MemberSearchResponse {
  query: string
  count: number
  results: MemberSearchResult[]
}

const memberService = {
  // Get all members (paginated)
  async getMembers(filters: MemberFilters = {}): Promise<PaginatedResponse<Member>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.type) params.append('type', filters.type)
    if (filters.status) params.append('status', filters.status)
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())
    
    const response = await api.get<PaginatedResponse<Member>>(`/members?${params.toString()}`)
    return response.data
  },
  
  // Get single member
  async getMember(id: number): Promise<ApiResponse<Member>> {
    const response = await api.get<ApiResponse<Member>>(`/members/${id}`)
    return response.data
  },

  /** Riwayat perubahan & verifikasi anggota (R22). */
  async getMemberAuditLogs(
    id: number
  ): Promise<ApiResponse<{ member_id: number; logs: MemberAuditLogEntry[] }>> {
    const response = await api.get<ApiResponse<{ member_id: number; logs: MemberAuditLogEntry[] }>>(
      `/members/${id}/audit-logs`
    )
    return response.data
  },
  
  // Create member
  async createMember(data: MemberFormData): Promise<ApiResponse<Member>> {
    const response = await api.post<ApiResponse<Member>>('/members', data)
    return response.data
  },

  // Cek akun existing berdasarkan email (untuk opsi "pakai akun existing")
  async lookupUser(email: string): Promise<LookupUserResponse> {
    const response = await api.get<ApiResponse<LookupUserResponse>>('/members/lookup-user', {
      params: { email }
    })
    return response.data.data
  },
  
  // Update member
  async updateMember(id: number, data: Partial<MemberFormData>): Promise<ApiResponse<Member>> {
    const response = await api.put<ApiResponse<Member>>(`/members/${id}`, data)
    return response.data
  },
  
  // Delete member
  async deleteMember(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/members/${id}`)
    return response.data
  },
  
  // Update member status
  async updateStatus(id: number, status: 'active' | 'blocked' | 'pending' | 'expired'): Promise<ApiResponse<Member>> {
    const response = await api.post<ApiResponse<Member>>(`/members/${id}/toggle-status`, { status })
    return response.data
  },
  
  // Get member borrowing history
  async getBorrowingHistory(id: number): Promise<ApiResponse<any[]>> {
    const response = await api.get<ApiResponse<any[]>>(`/members/${id}/borrowings`)
    return response.data
  },
  
  // Cari anggota cepat untuk meja layanan (nama / nomor anggota / telepon / email)
  async searchMembers(query: string, limit = 15): Promise<ApiResponse<MemberSearchResponse>> {
    const response = await api.get<ApiResponse<MemberSearchResponse>>('/members/search', {
      params: { q: query, limit }
    })
    return response.data
  },

  // Tautkan akun login ke anggota yang sebelumnya didaftarkan tanpa akun
  async linkAccount(id: number, data: { email: string; password: string }): Promise<ApiResponse<{ member: Member }>> {
    const response = await api.post<ApiResponse<{ member: Member }>>(`/members/${id}/link-account`, data)
    return response.data
  },

  // Reset password anggota (menulis ke users.password — BE-26)
  async resetPassword(id: number, newPassword: string): Promise<ApiResponse<null>> {
    const response = await api.post<ApiResponse<null>>(`/members/${id}/reset-password`, {
      new_password: newPassword
    })
    return response.data
  },

  /**
   * Catat verifikasi identitas fisik oleh petugas (R4).
   * Hanya menyimpan hasil pemeriksaan: jenis dokumen, petugas, waktu.
   */
  async verifyIdentity(
    id: number,
    data: { identity_checked_type: string; identity_check_confirmed: boolean; note?: string }
  ): Promise<ApiResponse<Member>> {
    const response = await api.post<ApiResponse<Member>>(`/members/${id}/verify-identity`, data)
    return response.data
  },

}

export default memberService
