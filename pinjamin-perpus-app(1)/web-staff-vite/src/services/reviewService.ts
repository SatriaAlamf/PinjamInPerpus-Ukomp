import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { BookReview, ReviewReply } from '@/types'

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
    if (filters.is_reported !== undefined) params.append('reported', filters.is_reported ? '1' : '0')
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())
    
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
    const response = await api.post<ApiResponse<BookReview>>(`/reviews/${id}/unreport`)
    return response.data
  },
  
  // Get review statistics
  async getStatistics(): Promise<ApiResponse<{
    total_reviews: number
    reported_reviews: number
    average_rating: number
    rating_distribution: Array<{ rating: number; count: number }>
  }>> {
    const response = await api.get<ApiResponse<any>>('/reviews/statistics')
    return response.data
  },

  // ==================== REPLY MODERATION ====================

  // Get all replies (paginated, staff moderation)
  async getAllReplies(params: {
    search?: string
    hidden?: boolean
    page?: number
    per_page?: number
  } = {}): Promise<PaginatedResponse<ReviewReply>> {
    const queryParams = new URLSearchParams()
    if (params.search) queryParams.append('search', params.search)
    if (params.hidden !== undefined) queryParams.append('hidden', params.hidden ? '1' : '0')
    if (params.page) queryParams.append('page', params.page.toString())
    if (params.per_page) queryParams.append('per_page', params.per_page.toString())
    
    const response = await api.get<PaginatedResponse<ReviewReply>>(`/review-replies?${queryParams.toString()}`)
    return response.data
  },

  // Get replies for a specific review
  async getReviewReplies(reviewId: number): Promise<ApiResponse<ReviewReply[]>> {
    const response = await api.get<ApiResponse<ReviewReply[]>>(`/reviews/${reviewId}/replies`)
    return response.data
  },

  // Hide a reply (moderation)
  async hideReply(replyId: number, reason: string): Promise<ApiResponse<ReviewReply>> {
    const response = await api.post<ApiResponse<ReviewReply>>(`/review-replies/${replyId}/hide`, { reason })
    return response.data
  },

  // Unhide a reply
  async unhideReply(replyId: number): Promise<ApiResponse<ReviewReply>> {
    const response = await api.post<ApiResponse<ReviewReply>>(`/review-replies/${replyId}/unhide`)
    return response.data
  },

  // Delete a reply (staff)
  async deleteReply(replyId: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/review-replies/${replyId}`)
    return response.data
  }
}

export default reviewService
