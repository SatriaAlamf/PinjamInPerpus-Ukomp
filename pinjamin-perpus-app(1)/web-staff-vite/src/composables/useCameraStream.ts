/**
 * Satu sumber logika kamera untuk seluruh web staff.
 *
 * Aturan utama:
 * 1. HANYA SATU stream kamera yang aktif di seluruh aplikasi. Memulai kamera
 *    di satu fitur otomatis menghentikan stream fitur lain — tidak ada dua
 *    penggunaan kamera yang berjalan bersamaan (tidak ada "mirroring"
 *    penggunaan kamera antar komponen).
 * 2. Preview TIDAK dimirror: video dirender apa adanya dari sensor kamera,
 *    tanpa transformasi CSS apa pun.
 * 3. Semua komponen (scan QR eksemplar, foto member/KTP) memakai composable
 *    ini, jadi perilaku izin, error, torch, dan ganti kamera selalu sama.
 */
import { onBeforeUnmount, ref } from 'vue'

export type FacingMode = 'environment' | 'user'

export interface CameraStreamOptions {
  /** Kamera belakang (environment) secara default; `user` untuk kamera depan. */
  facingMode?: FacingMode
  width?: number
  height?: number
  /** Dipanggil saat stream instance ini dimatikan oleh instance lain. */
  onExternalStop?: () => void
}
/** Kamera hanya bisa dipakai bila browser mendukung getUserMedia. */
export const isCameraSupported = () =>
  typeof window !== 'undefined' && typeof navigator.mediaDevices?.getUserMedia === 'function'

// ---- Registry global: pemilik stream kamera aktif saat ini -----------------
let activeOwner: symbol | null = null
let activeRelease: (() => void) | null = null

const releaseActiveCamera = () => {
  activeRelease?.()
  activeRelease = null
  activeOwner = null
}

export function useCameraStream(options: CameraStreamOptions = {}) {
  const {
    facingMode: initialFacing = 'environment',
    width = 1280,
    height = 720,
    onExternalStop,
  } = options

  const videoRef = ref<HTMLVideoElement | null>(null)
  const active = ref(false)
  const starting = ref(false)
  const error = ref<string | null>(null)
  const deviceCount = ref(0)
  const facingMode = ref<FacingMode>(initialFacing)
  const torchOn = ref(false)
  const torchAvailable = ref(false)

  const supported = isCameraSupported()
  const owner = Symbol('camera-owner')
  let stream: MediaStream | null = null

  /** Matikan stream milik instance ini (dipakai sendiri atau oleh instance lain). */
  const release = () => {
    if (stream) {
      stream.getTracks().forEach((track) => track.stop())
      stream = null
    }
    if (videoRef.value) videoRef.value.srcObject = null
    active.value = false
    torchOn.value = false
    if (activeOwner === owner) {
      activeOwner = null
      activeRelease = null
    }
  }

  /** Dipanggil instance lain yang mengambil alih kamera. */
  const releaseForTakeover = () => {
    release()
    onExternalStop?.()
  }

  const start = async (): Promise<boolean> => {
    // Aturan satu kamera: hentikan pemakai lain sebelum menyalakan punya kita.
    if (activeOwner !== null && activeOwner !== owner) {
      releaseActiveCamera()
    }

    error.value = null

    if (!supported) {
      error.value = 'Browser ini tidak mendukung akses kamera.'
      return false
    }

    starting.value = true
    try {
      const devices = await navigator.mediaDevices.enumerateDevices()
      deviceCount.value = devices.filter((device) => device.kind === 'videoinput').length

      stream = await navigator.mediaDevices.getUserMedia({
        video: {
          facingMode: facingMode.value,
          width: { ideal: width },
          height: { ideal: height },
        },
        audio: false,
      })

      const video = videoRef.value
      if (!video) {
        release()
        return false
      }
      video.srcObject = stream
      await video.play().catch(() => {})

      const track = stream.getVideoTracks()[0]
      const capabilities = (track?.getCapabilities?.() ?? {}) as { torch?: boolean }
      torchAvailable.value = Boolean(capabilities.torch)

      active.value = true
      activeOwner = owner
      activeRelease = releaseForTakeover
      return true
    } catch (err) {
      const name = (err as { name?: string }).name
      if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
        error.value = 'Izin kamera ditolak. Aktifkan izin kamera di browser lalu coba lagi.'
      } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
        error.value = 'Kamera tidak ditemukan pada perangkat ini.'
      } else if (name === 'NotReadableError') {
        error.value = 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.'
      } else {
        error.value =
          (err as { message?: string }).message || 'Kamera gagal dimulai. Coba lagi.'
      }
      release()
      return false
    } finally {
      starting.value = false
    }
  }

  const stop = () => {
    release()
  }

  const toggleTorch = async () => {
    const track = stream?.getVideoTracks()[0]
    if (!track) return
    try {
      await (
        track as MediaStreamTrack & { applyConstraints: (c: unknown) => Promise<void> }
      ).applyConstraints({ advanced: [{ torch: !torchOn.value }] })
      torchOn.value = !torchOn.value
    } catch {
      torchAvailable.value = false
    }
  }

  const switchCamera = async () => {
    facingMode.value = facingMode.value === 'environment' ? 'user' : 'environment'
    await start()
  }

  /**
   * Ambil frame video saat ini sebagai Data URL JPEG.
   * Digambar apa adanya (tanpa pencerminan) sesuai yang tampil di preview.
   */
  const captureToDataUrl = (quality = 0.85): string | null => {
    const video = videoRef.value
    if (!video || !video.videoWidth) return null

    const canvas = document.createElement('canvas')
    canvas.width = video.videoWidth
    canvas.height = video.videoHeight
    const ctx = canvas.getContext('2d')
    if (!ctx) return null
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height)
    return canvas.toDataURL('image/jpeg', quality)
  }

  onBeforeUnmount(() => {
    if (activeOwner === owner) releaseActiveCamera()
    else release()
  })

  return {
    videoRef,
    active,
    starting,
    error,
    deviceCount,
    facingMode,
    torchOn,
    torchAvailable,
    supported,
    start,
    stop,
    toggleTorch,
    switchCamera,
    captureToDataUrl,
  }
}
