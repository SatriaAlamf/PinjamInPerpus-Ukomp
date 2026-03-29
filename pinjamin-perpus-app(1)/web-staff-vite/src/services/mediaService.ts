import api, { type ApiResponse, type PaginatedResponse } from './api'

const API_BASE_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api'

const getApiOrigin = () => {
  try {
    return new URL(API_BASE_URL).origin
  } catch {
    return window.location.origin
  }
}

export const resolveMediaUrl = (rawUrl?: string | null, fallbackPath?: string): string => {
  const origin = getApiOrigin()

  if (rawUrl && /^https?:\/\//i.test(rawUrl)) {
    return rawUrl
  }

  if (rawUrl && rawUrl.startsWith('/')) {
    return `${origin}${rawUrl}`
  }

  if (rawUrl && rawUrl.trim() !== '') {
    return `${origin}/${rawUrl.replace(/^\/+/, '')}`
  }

  if (fallbackPath && fallbackPath.trim() !== '') {
    return `${origin}/storage/${fallbackPath.replace(/^\/+/, '')}`
  }

  return ''
}

export interface MediaFolder {
  path: string
  name: string
  depth: number
  file_count: number
  total_size: number
}

export interface MediaAsset {
  path: string
  name: string
  folder: string
  url: string
  size: number
  mime_type: string
  last_modified: string
}

export interface MediaUploadResponse {
  path: string
  folder: string
  name: string
  url: string
  size: number
  mime_type: string
}

const mediaService = {
  async getFolders(): Promise<ApiResponse<MediaFolder[]>> {
    const response = await api.get<ApiResponse<MediaFolder[]>>('/media/folders')
    return response.data
  },

  async getAssets(params: { folder?: string; search?: string; page?: number; per_page?: number } = {}): Promise<PaginatedResponse<MediaAsset>> {
    const query = new URLSearchParams()

    if (params.folder) query.append('folder', params.folder)
    if (params.search) query.append('search', params.search)
    if (params.page) query.append('page', params.page.toString())
    if (params.per_page) query.append('per_page', params.per_page.toString())

    const response = await api.get<PaginatedResponse<MediaAsset>>(`/media/assets?${query.toString()}`)
    return {
      ...response.data,
      data: response.data.data.map((item) => ({
        ...item,
        url: resolveMediaUrl(item.url, item.path)
      }))
    }
  },

  async upload(file: File, folder?: string): Promise<ApiResponse<MediaUploadResponse>> {
    const formData = new FormData()
    formData.append('file', file)
    if (folder) {
      formData.append('folder', folder)
    }

    const response = await api.post<ApiResponse<MediaUploadResponse>>('/media/upload', formData, {
      headers: {
        'Content-Type': 'multipart/form-data'
      }
    })

    return {
      ...response.data,
      data: {
        ...response.data.data,
        url: resolveMediaUrl(response.data.data.url, response.data.data.path)
      }
    }
  },

  async createFolder(folder: string): Promise<ApiResponse<{ path: string }>> {
    const response = await api.post<ApiResponse<{ path: string }>>('/media/folders', { folder })
    return response.data
  },

  async move(path: string, target_folder: string): Promise<ApiResponse<{ path: string; url: string }>> {
    const response = await api.post<ApiResponse<{ path: string; url: string }>>('/media/move', { path, target_folder })
    return {
      ...response.data,
      data: {
        ...response.data.data,
        url: resolveMediaUrl(response.data.data.url, response.data.data.path)
      }
    }
  },

  async renameFile(path: string, new_name: string): Promise<ApiResponse<{ path: string; url: string; name: string }>> {
    const response = await api.patch<ApiResponse<{ path: string; url: string; name: string }>>('/media/file/rename', { path, new_name })
    return {
      ...response.data,
      data: {
        ...response.data.data,
        url: resolveMediaUrl(response.data.data.url, response.data.data.path)
      }
    }
  },

  async renameFolder(folder: string, new_name: string): Promise<ApiResponse<{ path: string; name: string }>> {
    const response = await api.patch<ApiResponse<{ path: string; name: string }>>('/media/folder/rename', { folder, new_name })
    return response.data
  },

  async removeFolder(folder: string): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>('/media/folder', { data: { folder } })
    return response.data
  },

  async remove(path: string): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>('/media/asset', { data: { path } })
    return response.data
  }
}

export default mediaService
