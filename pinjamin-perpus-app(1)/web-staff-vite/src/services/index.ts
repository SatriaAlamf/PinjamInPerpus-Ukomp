// Export all services
export { default as api } from './api'
export { default as authService } from './authService'
export { default as bookService } from './bookService'
export { default as categoryService } from './categoryService'
export { default as memberService } from './memberService'
export { default as borrowingService } from './borrowingService'
export { default as extensionService } from './extensionService'
export { default as dashboardService } from './dashboardService'
export { default as reportService } from './reportService'
export { default as confirmationService } from './confirmationService'
export { default as notificationService } from './notificationService'
export { default as userService } from './userService'
export { default as mediaService } from './mediaService'
export { default as fineService } from './fineService'
export { default as membershipService } from './membershipService'
export { default as staffService } from './staffService'
export { default as roleService } from './roleService'
export { default as copyService } from './copyService'
export { default as communityService } from './communityService'

// Export types
export type { ApiResponse, PaginatedResponse } from './api'
export type { LoginCredentials, LoginResponse, RegisterData } from './authService'
export type { BookFilters, BookFormData } from './bookService'
export type { CategoryFormData } from './categoryService'
export type { MemberFilters, MemberFormData } from './memberService'
export type { BorrowingFilters, BorrowingFormData, ReturnData } from './borrowingService'
export type { ExtensionFilters } from './extensionService'
export type { DashboardStats, BorrowingTrend, CategoryDistribution, RecentActivity } from './dashboardService'
export type { ReportFilters, BorrowingReport, MemberReport, BookReport } from './reportService'
export type { ConfirmationCounts, AllConfirmations } from './confirmationService'
export type { NotificationFilters } from './notificationService'
export type { StaffFilters, StaffFormData, StaffWithPassword } from './staffService'
export type { RoleFormData, PermissionGroup } from './roleService'
export type { UserFilters, MobileUser } from './userService'
export type { MediaFolder, MediaAsset, MediaUploadResponse } from './mediaService'
export type {
  BookCopy,
  CopyEvent,
  CopyFilters,
  CopyStats,
  CopyRegistrationPayload,
  CopyRegistrationResult,
  CopyLookupResult,
  CopyQrPayload,
  CopyStatus,
  CopyCondition,
  Location as CopyLocation,
  LocationPayload,
  LabelPreviewItem,
  LabelPreviewResult
} from './copyService'
