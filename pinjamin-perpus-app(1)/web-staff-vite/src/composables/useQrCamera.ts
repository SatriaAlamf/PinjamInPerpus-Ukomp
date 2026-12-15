/**
 * Composable pemindaian QR kamera untuk eksemplar.
 *
 * Siklus hidup kamera (stream, torch, ganti kamera) DELEGASI ke
 * `useCameraStream` — satu sumber logika kamera untuk seluruh aplikasi,
 * hanya satu stream aktif, preview tanpa mirror. Composable ini hanya
 * menambahkan mesin dekode:
 *  - `BarcodeDetector` bawaan browser (ChromeOS/Android/Edge baru) — paling cepat.
 *  - fallback `jsQR` (murni JS) untuk browser yang tidak punya BarcodeDetector,
 *    termasuk Chrome/Edge desktop Windows dan Firefox.
 */
import { ref } from 'vue'
import { useCameraStream } from './useCameraStream'

export interface QrCameraOptions {
  /** Dipanggil untuk setiap kode baru yang terbaca (sudah melewati cooldown). */
  onDetect: (code: string) => void
  /** Jeda minimal antar kode sama, dalam milidetik. */
  cooldownMs?: number
}

export type QrEngine = 'native' | 'jsqr' | null

/** Kamera hanya bisa dipakai bila browser mendukung getUserMedia. */
export const isCameraScanningSupported = () =>
  typeof window !== 'undefined' && typeof navigator.mediaDevices?.getUserMedia === 'function'

type NativeDetector = { detect: (source: CanvasImageSource) => Promise<{ rawValue: string }[]> }

export function useQrCamera({ onDetect, cooldownMs = 1500 }: QrCameraOptions) {
  const camera = useCameraStream({
    facingMode: 'environment',
    width: 1280,
    height: 720,
    // Stream dimatikan paksa oleh fitur lain → hentikan juga loop pemindaian.
    onExternalStop: () => stopScanning(),
  })

  const lastCode = ref<string | null>(null)
  const engine = ref<QrEngine>(null)

  let detector: NativeDetector | null = null
  let jsqrDecode: ((data: Uint8ClampedArray, w: number, h: number) => { data: string } | null) | null = null
  let timer: ReturnType<typeof setInterval> | null = null
  let audioContext: AudioContext | null = null
  let cooling = false

  /** Label QR boleh berupa JSON (`copy_code`/`code`/`ulid`) atau teks kode. */
  const extractCode = (raw: string): string => {
    const value = raw.trim()
    if (!value) return ''
    if (value.startsWith('{')) {
      try {
        const data = JSON.parse(value) as Record<string, unknown>
        const code = data.copy_code ?? data.code ?? data.ulid
        if (typeof code === 'string' && code.trim() !== '') return code.trim()
      } catch {
        /* bukan JSON valid → gunakan teks mentah */
      }
    }
    return value
  }

  const beep = () => {
    try {
      const Ctor =
        window.AudioContext ??
        (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext
      if (!Ctor) return
      audioContext ??= new Ctor()
      const ctx = audioContext
      if (ctx.state === 'suspended') void ctx.resume()
      const osc = ctx.createOscillator()
      const gain = ctx.createGain()
      osc.type = 'sine'
      osc.frequency.value = 880
      gain.gain.value = 0.06
      osc.connect(gain).connect(ctx.destination)
      osc.start()
      osc.stop(ctx.currentTime + 0.08)
    } catch {
      /* bunyi opsional */
    }
  }

  const buzz = () => {
    try {
      navigator.vibrate?.(40)
    } catch {
      /* getar opsional */
    }
  }

  const stopScanning = () => {
    if (timer) {
      clearInterval(timer)
      timer = null
    }
    lastCode.value = null
  }

  /** Siapkan mesin dekode: native bila ada, jika tidak jsQR (dimuat dinamis). */
  const prepareEngine = async () => {
    const Native = (window as unknown as { BarcodeDetector?: new (o: { formats: string[] }) => NativeDetector })
      .BarcodeDetector
    if (Native) {
      try {
        detector = new Native({ formats: ['qr_code'] })
        engine.value = 'native'
        return
      } catch {
        detector = null
      }
    }
    const mod = (await import('jsqr')).default
    jsqrDecode = (data, w, h) => {
      const result = mod(data, w, h, { inversionAttempts: 'dontInvert' })
      return result?.data ? { data: result.data } : null
    }
    engine.value = 'jsqr'
  }

  /** Ambil satu frame video sebagai ImageData berukuran kecil (cepat didekode). */
  const grabFrame = (video: HTMLVideoElement): ImageData | null => {
    const maxWidth = 640
    const ratio = video.videoWidth ? Math.min(1, maxWidth / video.videoWidth) : 1
    const width = Math.max(1, Math.round((video.videoWidth || maxWidth) * ratio))
    const height = Math.max(1, Math.round((video.videoHeight || 480) * ratio))

    const canvas = document.createElement('canvas')
    canvas.width = width
    canvas.height = height
    const ctx = canvas.getContext('2d', { willReadFrequently: true })
    if (!ctx) return null
    ctx.drawImage(video, 0, 0, width, height)
    return ctx.getImageData(0, 0, width, height)
  }

  const readFrame = async (video: HTMLVideoElement): Promise<string | null> => {
    if (detector) {
      const results = await detector.detect(video)
      return results[0]?.rawValue ?? null
    }
    if (jsqrDecode) {
      const frame = grabFrame(video)
      if (!frame) return null
      return jsqrDecode(frame.data, frame.width, frame.height)?.data ?? null
    }
    return null
  }

  /** Siapkan mesin dekode + mulai loop pemindaian (stream diasumsukan aktif). */
  const beginScanning = async () => {
    await prepareEngine()
    if (!detector && !jsqrDecode) {
      camera.error.value = 'Dekoder QR gagal dimuat. Muat ulang halaman lalu coba lagi.'
      camera.stop()
      return
    }

    timer = setInterval(async () => {
      const el = camera.videoRef.value
      if (!el || cooling || !camera.active.value) return
      if (el.readyState < 2) return
      try {
        const raw = await readFrame(el)
        if (!raw) return
        const code = extractCode(raw)
        if (!code || code === lastCode.value) return

        lastCode.value = code
        cooling = true
        beep()
        buzz()
        onDetect(code)
        setTimeout(() => {
          cooling = false
        }, cooldownMs)
      } catch {
        /* frame gagal dibaca → lanjutkan */
      }
    }, 200)
  }

  const start = async () => {
    stopScanning()
    lastCode.value = null

    const ok = await camera.start()
    if (!ok) {
      // error sudah diisi oleh useCameraStream
      return
    }

    await beginScanning()
  }

  const stop = () => {
    stopScanning()
    camera.stop()
  }

  return {
    videoRef: camera.videoRef,
    active: camera.active,
    starting: camera.starting,
    error: camera.error,
    lastCode,
    torchOn: camera.torchOn,
    torchAvailable: camera.torchAvailable,
    deviceCount: camera.deviceCount,
    engine,
    supported: camera.supported,
    start,
    stop,
    toggleTorch: camera.toggleTorch,
    switchCamera: async () => {
      stopScanning()
      await camera.switchCamera()
      if (camera.active.value) await beginScanning()
    },
  }
}
