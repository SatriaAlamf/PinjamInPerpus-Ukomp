import axios from 'axios'

/**
 * Data wilayah Indonesia (provinsi → kabupaten/kota → kecamatan → kelurahan).
 *
 * Sumber: wilayah.id (kode BPS). API pihak ketiga sesuai keputusan revisi
 * keanggotaan, jadi SEMUA panggilan harus tahan gagal: komponen pemanggil
 * wajib menyediakan mode isi manual saat jaringan/API tidak tersedia.
 *
 * Hasil disimpan di cache memori + localStorage (24 jam) agar petugas tidak
 * menunggu berulang kali saat membuka form.
 */

export interface Region {
  code: string
  name: string
}

export interface RegionValue {
  province_code: string
  province_name: string
  city_code: string
  city_name: string
  district_code: string
  district_name: string
  village_code: string
  village_name: string
}

export const emptyRegion = (): RegionValue => ({
  province_code: '',
  province_name: '',
  city_code: '',
  city_name: '',
  district_code: '',
  district_name: '',
  village_code: '',
  village_name: ''
})

const BASE_URL = 'https://wilayah.id/api'
const CACHE_TTL_MS = 24 * 60 * 60 * 1000
const CACHE_PREFIX = 'pinjamin.region.'
const TIMEOUT_MS = 8000

const memory = new Map<string, Region[]>()

function readCache(key: string): Region[] | null {
  try {
    const raw = localStorage.getItem(CACHE_PREFIX + key)
    if (!raw) return null
    const parsed = JSON.parse(raw) as { at: number; data: Region[] }
    if (!parsed?.data || Date.now() - parsed.at > CACHE_TTL_MS) return null
    return parsed.data
  } catch {
    return null
  }
}

function writeCache(key: string, data: Region[]): void {
  try {
    localStorage.setItem(CACHE_PREFIX + key, JSON.stringify({ at: Date.now(), data }))
  } catch {
    // Kuota penuh / mode privat: cache memori tetap dipakai.
  }
}

async function fetchRegions(path: string): Promise<Region[]> {
  if (memory.has(path)) return memory.get(path) as Region[]

  const cached = readCache(path)
  if (cached) {
    memory.set(path, cached)
    return cached
  }

  const response = await axios.get(path.startsWith('http') ? path : `${BASE_URL}${path}`, {
    timeout: TIMEOUT_MS
  })

  const body = response.data as { data?: unknown } | unknown[]
  const list = Array.isArray(body) ? body : (body?.data as unknown[]) ?? []

  const regions: Region[] = list
    .map((item) => {
      const row = item as { code?: string; id?: string; name?: string }
      return {
        code: String(row.code ?? row.id ?? ''),
        name: String(row.name ?? '')
      }
    })
    .filter((row) => row.code !== '' && row.name !== '')

  memory.set(path, regions)
  writeCache(path, regions)

  return regions
}

export const regionService = {
  provinces: (): Promise<Region[]> => fetchRegions('/provinces.json'),
  regencies: (provinceCode: string): Promise<Region[]> =>
    fetchRegions(`/regencies/${encodeURIComponent(provinceCode)}.json`),
  districts: (regencyCode: string): Promise<Region[]> =>
    fetchRegions(`/districts/${encodeURIComponent(regencyCode)}.json`),
  villages: (districtCode: string): Promise<Region[]> =>
    fetchRegions(`/villages/${encodeURIComponent(districtCode)}.json`)
}

export default regionService
