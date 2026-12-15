import { ref, onUnmounted } from 'vue'

declare global {
  interface Window {
    turnstile?: {
      render: (el: string | HTMLElement, opts: Record<string, unknown>) => string
      reset: (id?: string) => void
      remove: (id?: string) => void
    }
  }
}

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'

/** Pemuatan script di-cache untuk seluruh aplikasi (cukup sekali). */
let scriptPromise: Promise<void> | null = null

function loadScript(): Promise<void> {
  if (window.turnstile) return Promise.resolve()
  if (scriptPromise) return scriptPromise

  scriptPromise = new Promise<void>((resolve, reject) => {
    const el = document.createElement('script')
    el.src = SCRIPT_SRC
    el.async = true
    el.defer = true
    el.onload = () => resolve()
    el.onerror = () => {
      // Izinkan percobaan ulang pada mount berikutnya.
      scriptPromise = null
      reject(new Error('turnstile_script_failed'))
    }
    document.head.appendChild(el)
  })

  return scriptPromise
}

export interface TurnstileCallbacks {
  onToken: (token: string) => void
  onError: (code: string) => void
  onExpired: () => void
}

/**
 * Pemuatan & pengendalian widget Cloudflare Turnstile.
 *
 * Widget TIDAK menyimpan token di localStorage — token hanya hidup di memori
 * komponen sampai dikirim sekali ke server.
 */
export function useTurnstile() {
  const ready = ref(false)
  const error = ref<string | null>(null)
  let widgetId: string | null = null

  async function mount(
    container: HTMLElement,
    sitekey: string,
    action: string,
    cb: TurnstileCallbacks
  ): Promise<void> {
    error.value = null

    try {
      await loadScript()
      if (!window.turnstile) throw new Error('turnstile_unavailable')

      widgetId = window.turnstile.render(container, {
        sitekey,
        action,
        theme: 'auto',
        language: 'id',
        callback: cb.onToken,
        'error-callback': (code: string) => cb.onError(code || 'widget_error'),
        'expired-callback': cb.onExpired,
        'timeout-callback': () => cb.onError('timeout'),
      })

      ready.value = true
    } catch (e) {
      const code = (e as Error).message || 'widget_error'
      error.value = code
      cb.onError(code)
    }
  }

  function reset(): void {
    if (widgetId && window.turnstile) {
      try {
        window.turnstile.reset(widgetId)
      } catch {
        /* widget sudah dibuang */
      }
    }
  }

  function unmount(): void {
    if (widgetId && window.turnstile) {
      try {
        window.turnstile.remove(widgetId)
      } catch {
        /* sudah hilang */
      }
    }
    widgetId = null
  }

  onUnmounted(unmount)

  return { ready, error, mount, reset, unmount }
}
