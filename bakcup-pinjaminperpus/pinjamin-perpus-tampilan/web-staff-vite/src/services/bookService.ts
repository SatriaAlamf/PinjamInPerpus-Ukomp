import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { Book } from '@/types'

export interface BookFilters {
  search?: string
  category_id?: number
  status?: string
  page?: number
  per_page?: number
}

export interface BookFormData {
  isbn: string
  title: string
  author: string
  publisher: string
  publish_year: number
  category_id: number
  description?: string
  cover?: string
  stock: number
  pages?: number
  language?: string
}

const bookService = {
  // Get all books (paginated)
  async getBooks(filters: BookFilters = {}): Promise<PaginatedResponse<Book>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.category_id) params.append('category_id', filters.category_id.toString())
    if (filters.status) params.append('status', filters.status)
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())
    
    const response = await api.get<PaginatedResponse<Book>>(`/books?${params.toString()}`)
    return response.data
  },
  
  // Get single book
  async getBook(id: number): Promise<ApiResponse<Book>> {
    const response = await api.get<ApiResponse<Book>>(`/books/${id}`)
    return response.data
  },
  
  // Create book
  async createBook(data: BookFormData): Promise<ApiResponse<Book>> {
    const response = await api.post<ApiResponse<Book>>('/books', data)
    return response.data
  },
  
  // Update book
  async updateBook(id: number, data: Partial<BookFormData>): Promise<ApiResponse<Book>> {
    const response = await api.put<ApiResponse<Book>>(`/books/${id}`, data)
    return response.data
  },
  
  // Delete book
  async deleteBook(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/books/${id}`)
    return response.data
  },
  
  // Update book stock
  async updateStock(id: number, data: { total_copies?: number; available_copies?: number }): Promise<ApiResponse<Book>> {
    const response = await api.put<ApiResponse<Book>>(`/books/${id}/stock`, data)
    return response.data
  },
  
  // Search books by ISBN
  async searchByIsbn(isbn: string): Promise<ApiResponse<Book>> {
    const response = await api.get<ApiResponse<Book>>(`/books/isbn/${isbn}`)
    return response.data
  },
  
  // Get book statistics
  async getStatistics(): Promise<ApiResponse<{
    total_books: number
    available_books: number
    borrowed_books: number
    by_category: Array<{ category: string; count: number }>
  }>> {
    const response = await api.get<ApiResponse<any>>('/books/statistics')
    return response.data
  }
}

export default bookService
