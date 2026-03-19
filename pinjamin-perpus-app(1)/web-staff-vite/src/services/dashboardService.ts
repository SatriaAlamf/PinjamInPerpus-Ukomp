import api, { type ApiResponse } from './api'

export interface DashboardStats {
  total_books: number
  total_members: number
  active_borrowings: number
  overdue_borrowings: number
  pending_extensions: number
  reported_reviews: number
  books_available: number
  new_members_this_month: number
}

export interface BorrowingTrend {
  date: string
  borrowings: number
  returns: number
}

export interface CategoryDistribution {
  category: string
  count: number
}

export interface RecentActivity {
  id: number
  type: 'borrowing' | 'return' | 'extension' | 'member_registration'
  description: string
  timestamp: string
  actor?: string
}

const dashboardService = {
  // Get main dashboard statistics
  async getStatistics(): Promise<ApiResponse<DashboardStats>> {
    const response = await api.get<ApiResponse<any>>('/dashboard')
    // Transform backend response to expected format
    const data = response.data.data
    return {
      success: response.data.success,
      data: {
        total_books: data.statistics?.total_books || 0,
        total_members: data.statistics?.total_members || 0,
        active_borrowings: data.statistics?.active_borrowings || 0,
        overdue_borrowings: data.pending_items?.overdue_books || 0,
        pending_extensions: data.pending_items?.pending_extensions || 0,
        reported_reviews: 0,
        books_available: data.statistics?.total_books || 0,
        new_members_this_month: data.period_statistics?.new_members || 0
      }
    }
  },
  
  // Get borrowing trends (last 7 or 30 days)
  async getBorrowingTrends(days: number = 7): Promise<ApiResponse<BorrowingTrend[]>> {
    const response = await api.get<ApiResponse<any[]>>(`/dashboard/borrowing-chart?days=${days}`)
    // Transform backend response to expected format
    const chartData = response.data.data || []
    return {
      success: response.data.success,
      data: chartData.map((item: any) => ({
        date: item.date,
        borrowings: item.borrowed || 0,
        returns: item.returned || 0
      }))
    }
  },
  
  // Get category distribution
  async getCategoryDistribution(): Promise<ApiResponse<CategoryDistribution[]>> {
    const response = await api.get<ApiResponse<any[]>>('/dashboard/category-distribution')
    return response.data
  },
  
  // Get recent activities
  async getRecentActivities(limit: number = 10): Promise<ApiResponse<RecentActivity[]>> {
    const response = await api.get<ApiResponse<RecentActivity[]>>(`/dashboard/recent-activities?limit=${limit}`)
    return response.data
  },
  
  // Get popular books
  async getPopularBooks(limit: number = 5): Promise<ApiResponse<any[]>> {
    const response = await api.get<ApiResponse<any[]>>(`/dashboard/popular-books?limit=${limit}`)
    return response.data
  },
  
  // Get active members (most borrowings)
  async getActiveMembers(limit: number = 5): Promise<ApiResponse<any[]>> {
    const response = await api.get<ApiResponse<any[]>>(`/dashboard/active-members?limit=${limit}`)
    return response.data
  }
}

export default dashboardService
