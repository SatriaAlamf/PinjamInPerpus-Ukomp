import api, { type ApiResponse } from './api'
import type { Permission, Role } from '@/types'

export interface RoleFormData {
  slug: string
  name: string
  description?: string
  permissions?: string[]
}

export interface PermissionGroup {
  module: string
  permissions: Permission[]
}

const roleService = {
  async getRoles(): Promise<ApiResponse<Role[]>> {
    const response = await api.get<ApiResponse<Role[]>>('/roles')
    return response.data
  },

  async getRole(id: number): Promise<ApiResponse<Role>> {
    const response = await api.get<ApiResponse<Role>>(`/roles/${id}`)
    return response.data
  },

  async createRole(data: RoleFormData): Promise<ApiResponse<Role>> {
    const response = await api.post<ApiResponse<Role>>('/roles', data)
    return response.data
  },

  async updateRole(id: number, data: Partial<RoleFormData>): Promise<ApiResponse<Role>> {
    const response = await api.put<ApiResponse<Role>>(`/roles/${id}`, data)
    return response.data
  },

  async deleteRole(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/roles/${id}`)
    return response.data
  },

  async getPermissions(): Promise<ApiResponse<PermissionGroup[]>> {
    const response = await api.get<ApiResponse<PermissionGroup[]>>('/permissions')
    return response.data
  },
}

export default roleService
