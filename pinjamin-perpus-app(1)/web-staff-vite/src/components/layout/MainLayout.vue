<script setup lang="ts">
import { onMounted, ref } from 'vue'
import TheSidebar from './TheSidebar.vue'
import TheHeader from './TheHeader.vue'

const isCollapsed = ref(false)
const isMobileOpen = ref(false)

const toggleSidebar = () => {
  isCollapsed.value = !isCollapsed.value
  localStorage.setItem('staff_sidebar_collapsed', isCollapsed.value ? '1' : '0')
}

const toggleMobile = () => {
  isMobileOpen.value = !isMobileOpen.value
}

const closeMobile = () => {
  isMobileOpen.value = false
}

onMounted(() => {
  isCollapsed.value = localStorage.getItem('staff_sidebar_collapsed') === '1'
})
</script>

<template>
  <div class="min-h-screen bg-gray-50">
    <TheSidebar
      :is-collapsed="isCollapsed"
      :is-mobile-open="isMobileOpen"
      @toggle-collapse="toggleSidebar"
      @toggle-mobile="toggleMobile"
      @close-mobile="closeMobile"
    />
    
    <div :class="['transition-all duration-300 min-w-0', isCollapsed ? 'lg:ml-20' : 'lg:ml-64']">
      <TheHeader />
      
      <main class="p-4 sm:p-6 min-w-0">
        <router-view v-slot="{ Component }">
          <Transition
            mode="out-in"
            enter-active-class="transition-opacity duration-200"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-200"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
          >
            <div class="min-w-0">
              <component :is="Component" />
            </div>
          </Transition>
        </router-view>
      </main>
    </div>
  </div>
</template>
