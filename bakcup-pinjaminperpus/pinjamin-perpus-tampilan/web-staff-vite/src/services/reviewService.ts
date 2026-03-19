import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { BookReview } from '@/types'

export interface ReviewFilters {
  book_id?: number
  member_id?: number
  rating?: number
  is_reported?: boolean
  page?: number
  per_page?: number
}

const reviewService = {
  // Get all reviews (paginated)
  async getReviews(filters: ReviewFilters = {}): Promise<PaginatedResponse<BookReview>> {
    const params = new URLSearchParams()
    if (filters.book_id) params.append('book_id', filters.book_id.toString())
    if (filters.member_id) params.append('member_id', filters.member_id.toString())
    if (filters.rating) params.append('rating', filters.rating.toString())
    if (filters.is_reported !== undefined) params.append('is_reported', filters.is_reported ? '1' : '0')
    if (filters.page) params.append('page', filters.page.toString())
    
    const response = await api.get<PaginatedResponse<BookReview>>(`/reviews?${params.toString()}`)
    return response.data
  },
  
  // Get single review
  async getReview(id: number): Promise<ApiResponse<BookReview>> {
    const response = await api.get<ApiResponse<BookReview>>(`/reviews/${id}`)
    return response.data
  },
  
  // Delete review (moderation)
  async deleteReview(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/reviews/${id}`)
    return response.data
  },
  
  // Get reported reviews
  async getReportedReviews(): Promise<ApiResponse<BookReview[]>> {
    const response = await api.get<ApiResponse<BookReview[]>>('/reviews/reported')
    return response.data
  },
  
  // Dismiss report (keep review)
  async dismissReport(id: number): Promise<ApiResponse<BookReview>> {
    const response = await api.put<ApiResponse<BookReview>>(`/reviews/${id}/unreport`)
    return response.data
  },
  
  // Get review statistics
  async getStatistics(): Promise<ApiResponse<{
    total_reviews: number
    reported_reviews: number
    average_rating: number
    rating_distribution: Array<{ rating: number; count: number }>
  }>> {
    const response = await api.get<ApiResponse<any>>('/book-reviews/statistics')
    return response.data
  }
}

export default reviewService
