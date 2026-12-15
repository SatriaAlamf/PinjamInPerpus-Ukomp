import api, { type ApiResponse } from './api'
import type { Category } from '@/types'

export interface CategoryFormData {
  name: string
  code?: string
  description: string
  /** Nama ikon lucide, dipakai Beranda bila belum ada gambar. */
  icon?: string
  /** Warna aksen (hex 7 karakter) untuk sampul generatif. */
  color?: string
  /** Urutan tampil pada grid kategori Beranda. */
  sort_order?: number
}

/** Payload tambahan khusus berkas gambar mosaic kategori. */
export interface CategoryCoverPayload {
  cover?: File | null
  remove_cover?: boolean
}

const buildFormData = (
  data: Partial<CategoryFormData>,
  extra: CategoryCoverPayload = {},
  method?: 'PUT'
): FormData => {
  const form = new FormData()

  if (method) {
    // Laravel hanya membaca berkas pada POST; method asli dikirim sebagai _method.
    form.append('_method', method)
  }

  if (data.name !== undefined) form.append('name', data.name)
  if (data.description !== undefined) form.append('description', data.description ?? '')
  if (data.icon !== undefined) form.append('icon', data.icon ?? '')
  if (data.color !== undefined) form.append('color', data.color ?? '')
  if (data.sort_order !== undefined) form.append('sort_order', String(data.sort_order))

  if (extra.cover) form.append('cover', extra.cover)
  if (extra.remove_cover) form.append('remove_cover', '1')

  return form
}

const categoryService = {
  // Get all categories
  async getCategories(): Promise<ApiResponse<Category[]>> {
    const response = await api.get<ApiResponse<Category[]>>('/categories')
    return response.data
  },

  // Get single category
  async getCategory(id: number): Promise<ApiResponse<Category>> {
    const response = await api.get<ApiResponse<Category>>(`/categories/${id}`)
    return response.data
  },

  // Create category (multipart agar gambar mosaic bisa ikut diunggah)
  async createCategory(
    data: CategoryFormData,
    extra: CategoryCoverPayload = {}
  ): Promise<ApiResponse<Category>> {
    const response = await api.post<ApiResponse<Category>>(
      '/categories',
      buildFormData(data, extra)
    )
    return response.data
  },

  // Update category
  async updateCategory(
    id: number,
    data: Partial<CategoryFormData>,
    extra: CategoryCoverPayload = {}
  ): Promise<ApiResponse<Category>> {
    const response = await api.post<ApiResponse<Category>>(
      `/categories/${id}`,
      buildFormData(data, extra, 'PUT')
    )
    return response.data
  },

  // Delete category
  async deleteCategory(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/categories/${id}`)
    return response.data
  },

  // Get category with books count
  async getCategoryWithBooks(id: number): Promise<ApiResponse<Category & { books_count: number }>> {
    const response = await api.get<ApiResponse<Category & { books_count: number }>>(`/categories/${id}?with_books=true`)
    return response.data
  }
}

export default categoryService
