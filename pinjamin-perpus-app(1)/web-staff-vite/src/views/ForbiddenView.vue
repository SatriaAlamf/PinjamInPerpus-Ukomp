<script setup lang="ts">
import { ref, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { BaseCard, BaseButton, BaseInput } from '@/components/common'
import { ShieldAlert, KeyRound } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const mustChangePassword = computed(
  () => route.query.reason === 'must_change_password' || authStore.mustChangePassword
)

const currentPassword = ref('')
const newPassword = ref('')
const confirmPassword = ref('')
const formError = ref<string | null>(null)
const isSubmitting = ref(false)

const submit = async () => {
  formError.value = null

  if (newPassword.value !== confirmPassword.value) {
    formError.value = 'Konfirmasi kata sandi tidak cocok.'
    return
  }

  isSubmitting.value = true
  try {
    const ok = await authStore.changePassword({
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: confirmPassword.value
    })

    if (!ok) {
      formError.value = authStore.error || 'Gagal mengubah kata sandi.'
      return
    }

    await router.replace({ name: 'Dashboard' })
  } finally {
    isSubmitting.value = false
  }
}

const goBack = () => {
  router.replace({ name: 'Dashboard' })
}
</script>

<template>
  <div class="min-h-screen flex items-center justify-center p-4 bg-gray-50">
    <BaseCard class="w-full max-w-lg">
      <div class="flex flex-col items-center text-center gap-3 mb-6">
        <div :class="['p-3 rounded-full', mustChangePassword ? 'bg-amber-50' : 'bg-red-50']">
          <KeyRound v-if="mustChangePassword" class="w-8 h-8 text-amber-600" />
          <ShieldAlert v-else class="w-8 h-8 text-red-600" />
        </div>
        <h1 class="text-xl font-bold text-gray-900">
          {{ mustChangePassword ? 'Ganti Kata Sandi Sementara' : 'Akses Ditolak' }}
        </h1>
        <p class="text-gray-500 text-sm">
          {{
            mustChangePassword
              ? 'Akun Anda memakai kata sandi sementara. Ganti terlebih dahulu sebelum memakai modul operasional.'
              : 'Role Anda tidak memiliki izin untuk membuka halaman ini. Hubungi administrator bila ini keliru.'
          }}
        </p>
      </div>

      <form v-if="mustChangePassword" class="space-y-4" @submit.prevent="submit">
        <BaseInput
          v-model="currentPassword"
          type="password"
          label="Kata Sandi Saat Ini"
          placeholder="Kata sandi sementara dari admin"
          required
        />
        <BaseInput
          v-model="newPassword"
          type="password"
          label="Kata Sandi Baru"
          placeholder="Minimal 8 karakter, huruf dan angka"
          required
        />
        <BaseInput
          v-model="confirmPassword"
          type="password"
          label="Konfirmasi Kata Sandi Baru"
          required
        />

        <div v-if="formError" class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
          {{ formError }}
        </div>

        <BaseButton type="submit" :loading="isSubmitting" class="w-full">
          Simpan Kata Sandi Baru
        </BaseButton>
      </form>

      <div v-else class="flex justify-center">
        <BaseButton variant="secondary" @click="goBack">Kembali ke Dashboard</BaseButton>
      </div>
    </BaseCard>
  </div>
</template>
