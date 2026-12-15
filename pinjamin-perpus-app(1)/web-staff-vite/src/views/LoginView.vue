<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { BaseButton, BaseInput, TurnstileWidget } from '@/components/common'
import { Library, Eye, EyeOff, AlertCircle } from 'lucide-vue-next'

const router = useRouter()
const authStore = useAuthStore()

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const rememberMe = ref(false)

// --- Cloudflare Turnstile ---------------------------------------------------
// Widget hanya dirender bila backend mengaktifkan enforcement. Saat
// TURNSTILE_ENFORCE=false, `captchaEnabled` tetap false dan form dapat dikirim
// seperti biasa (kill switch bekerja tanpa deploy frontend).
const turnstileToken = ref<string | null>(null)
const captchaEnabled = ref(false)
const captchaError = ref(false)
const captchaReset = ref(0)

const canSubmit = computed(() => {
  if (!captchaEnabled.value) return true
  return !!turnstileToken.value && !captchaError.value
})

// Clear error when inputs change
watch([email, password], () => {
  authStore.clearError()
})

const onCaptchaVerified = (token: string) => {
  turnstileToken.value = token || null
  captchaError.value = false
}

const onCaptchaError = () => {
  captchaError.value = true
  turnstileToken.value = null
}

const onCaptchaExpired = () => {
  turnstileToken.value = null
}

const handleLogin = async () => {
  if (!canSubmit.value) return

  const success = await authStore.login(email.value, password.value, turnstileToken.value)

  if (success) {
    router.push('/dashboard')
    return
  }

  // Token sekali pakai: apa pun hasilnya, minta token baru untuk percobaan
  // berikutnya. Tanpa ini, percobaan kedua akan mengirim token yang sudah
  // terpakai dan ditolak server.
  if (captchaEnabled.value) {
    turnstileToken.value = null
    captchaReset.value += 1
  }
}
</script>

<template>
  <div class="min-h-screen bg-gradient-to-br from-primary-50 via-white to-primary-100 flex items-center justify-center p-4">
    <!-- Background Decoration -->
    <div class="absolute inset-0 overflow-hidden pointer-events-none">
      <div class="absolute -top-40 -right-40 w-80 h-80 bg-primary-200 rounded-full opacity-30 blur-3xl"></div>
      <div class="absolute -bottom-40 -left-40 w-80 h-80 bg-primary-300 rounded-full opacity-30 blur-3xl"></div>
    </div>

    <div class="w-full max-w-md relative">
      <!-- Login Card -->
      <div class="bg-white rounded-2xl shadow-xl p-8 border border-gray-100">
        <!-- Logo & Title -->
        <div class="text-center mb-8">
          <div class="inline-flex items-center justify-center w-16 h-16 bg-primary-100 rounded-2xl mb-4">
            <Library class="w-8 h-8 text-primary-600" />
          </div>
          <h1 class="text-2xl font-bold text-gray-900">PinjamIn Perpus</h1>
          <p class="text-gray-500 mt-1">Staff Dashboard</p>
        </div>

        <!-- Error Alert -->
        <div v-if="authStore.error" class="mb-4 p-4 bg-red-50 border border-red-200 rounded-xl flex items-start gap-3">
          <AlertCircle class="w-5 h-5 text-red-500 flex-shrink-0 mt-0.5" />
          <div>
            <p class="text-sm font-medium text-red-800">Login Gagal</p>
            <p class="text-sm text-red-600 mt-1">{{ authStore.error }}</p>
          </div>
        </div>

        <!-- Login Form -->
        <form @submit.prevent="handleLogin" class="space-y-5">
          <BaseInput
            v-model="email"
            label="Email"
            type="email"
            placeholder="Masukkan email"
            required
            :disabled="authStore.loading"
          />

          <div class="relative">
            <BaseInput
              v-model="password"
              label="Password"
              :type="showPassword ? 'text' : 'password'"
              placeholder="Masukkan password"
              required
              :disabled="authStore.loading"
            />
            <button
              type="button"
              @click="showPassword = !showPassword"
              class="absolute right-3 top-9 text-gray-400 hover:text-gray-600"
              :disabled="authStore.loading"
            >
              <Eye v-if="!showPassword" class="w-5 h-5" />
              <EyeOff v-else class="w-5 h-5" />
            </button>
          </div>

          <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2 cursor-pointer">
              <input 
                v-model="rememberMe"
                type="checkbox" 
                class="w-4 h-4 rounded border-gray-300 text-primary-500 focus:ring-primary-500" 
                :disabled="authStore.loading"
              />
              <span class="text-gray-600">Ingat saya</span>
            </label>
            <a href="#" class="text-primary-600 hover:text-primary-700 font-medium">Lupa password?</a>
          </div>

          <!-- Verifikasi keamanan (Cloudflare Turnstile).
               Tidak dirender bila backend mematikan enforcement. -->
          <TurnstileWidget
            :reset-signal="captchaReset"
            @ready="captchaEnabled = $event"
            @verified="onCaptchaVerified"
            @error="onCaptchaError"
            @expired="onCaptchaExpired"
          />

          <BaseButton
            type="submit"
            class="w-full"
            size="lg"
            :loading="authStore.loading"
            :disabled="authStore.loading || !canSubmit"
          >
            {{ authStore.loading ? 'Memproses...' : 'Masuk' }}
          </BaseButton>
        </form>

      </div>

      <!-- Footer -->
      <p class="text-center text-sm text-gray-500 mt-6">
        &copy; 2026 PinjamIn Perpus. All rights reserved.
      </p>
    </div>
  </div>
</template>
