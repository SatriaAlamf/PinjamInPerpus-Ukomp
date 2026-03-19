import api, { type ApiResponse } from './api'
import type { Category } from '@/types'

export interface CategoryFormData {
  name: string
  code: string
  description?: string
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
  
  // Create category
  async createCategory(data: CategoryFormData): Promise<ApiResponse<Category>> {
    const response = await api.post<ApiResponse<Category>>('/categories', data)
    return response.data
  },
  
  // Update category
  async updateCategory(id: number, data: Partial<CategoryFormData>): Promise<ApiResponse<Category>> {
    const response = await api.put<ApiResponse<Category>>(`/categories/${id}`, data)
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
