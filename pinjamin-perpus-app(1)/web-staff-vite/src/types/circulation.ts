/** Tipe bersama untuk komponen Sirkulasi. */

export interface BasketItem {
  /** Kode eksemplar (unik per baris) atau penanda judul pada mode hibrida. */
  copy_code: string
  book_id: number
  title: string
  author?: string | null
  condition?: string | null
  location?: string | null
  warning?: string | null
}

export interface MemberLoanRow {
  id: number
  book_id: number
  due_date: string | null
  status: string
  fine?: number
  book?: { id: number; title: string; author?: string | null } | null
  book_copy?: { id: number; copy_code: string } | null
  book_copy_id?: number | null
}
