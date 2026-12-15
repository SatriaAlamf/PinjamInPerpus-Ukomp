<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import BaseSelect from './BaseSelect.vue'
import BaseInput from './BaseInput.vue'
import { regionService, type Region, type RegionValue } from '@/services/regionService'

interface Props {
  modelValue: RegionValue
  disabled?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  disabled: false
})

const emit = defineEmits<{
  'update:modelValue': [value: RegionValue]
}>()

const provinces = ref<Region[]>([])
const cities = ref<Region[]>([])
const districts = ref<Region[]>([])
const villages = ref<Region[]>([])

const loadingProvinces = ref(false)
const loadingCities = ref(false)
const loadingDistricts = ref(false)
const loadingVillages = ref(false)

const loadError = ref<string | null>(null)
// Saat API wilayah tidak bisa dihubungi, petugas tetap harus bisa
// mendaftarkan anggota: isi nama wilayah secara manual.
const manualMode = ref(false)

const toOptions = (items: Region[]) => items.map((item) => ({ value: item.code, label: item.name }))

const provinceOptions = computed(() => toOptions(provinces.value))
const cityOptions = computed(() => toOptions(cities.value))
const districtOptions = computed(() => toOptions(districts.value))
const villageOptions = computed(() => toOptions(villages.value))

const patch = (values: Partial<RegionValue>) => {
  emit('update:modelValue', { ...props.modelValue, ...values })
}

const nameOf = (items: Region[], code: string) => items.find((item) => item.code === code)?.name ?? ''

const loadProvinces = async () => {
  loadingProvinces.value = true
  loadError.value = null

  try {
    provinces.value = await regionService.provinces()
  } catch {
    loadError.value = 'Data wilayah tidak dapat dimuat. Isi nama wilayah secara manual.'
    manualMode.value = true
  } finally {
    loadingProvinces.value = false
  }
}

const loadCities = async (provinceCode: string) => {
  cities.value = []
  districts.value = []
  villages.value = []

  if (!provinceCode) return

  loadingCities.value = true
  try {
    cities.value = await regionService.regencies(provinceCode)
  } catch {
    manualMode.value = true
    loadError.value = 'Gagal memuat kota/kabupaten. Isi manual atau coba lagi.'
  } finally {
    loadingCities.value = false
  }
}

const loadDistricts = async (cityCode: string) => {
  districts.value = []
  villages.value = []

  if (!cityCode) return

  loadingDistricts.value = true
  try {
    districts.value = await regionService.districts(cityCode)
  } catch {
    manualMode.value = true
    loadError.value = 'Gagal memuat kecamatan. Isi manual atau coba lagi.'
  } finally {
    loadingDistricts.value = false
  }
}

const loadVillages = async (districtCode: string) => {
  villages.value = []

  if (!districtCode) return

  loadingVillages.value = true
  try {
    villages.value = await regionService.villages(districtCode)
  } catch {
    manualMode.value = true
    loadError.value = 'Gagal memuat kelurahan/desa. Isi manual atau coba lagi.'
  } finally {
    loadingVillages.value = false
  }
}

const onProvinceChange = async (value: string | number) => {
  const code = String(value)
  patch({
    province_code: code,
    province_name: nameOf(provinces.value, code),
    city_code: '',
    city_name: '',
    district_code: '',
    district_name: '',
    village_code: '',
    village_name: ''
  })
  await loadCities(code)
}

const onCityChange = async (value: string | number) => {
  const code = String(value)
  patch({
    city_code: code,
    city_name: nameOf(cities.value, code),
    district_code: '',
    district_name: '',
    village_code: '',
    village_name: ''
  })
  await loadDistricts(code)
}

const onDistrictChange = async (value: string | number) => {
  const code = String(value)
  patch({
    district_code: code,
    district_name: nameOf(districts.value, code),
    village_code: '',
    village_name: ''
  })
  await loadVillages(code)
}

const onVillageChange = (value: string | number) => {
  const code = String(value)
  patch({ village_code: code, village_name: nameOf(villages.value, code) })
}

const toggleManual = () => {
  manualMode.value = !manualMode.value
}

onMounted(async () => {
  await loadProvinces()

  // Saat mengedit anggota lama, kode wilayah sudah tersimpan: muat anaknya.
  if (props.modelValue.province_code) {
    await loadCities(props.modelValue.province_code)
  }
  if (props.modelValue.city_code) {
    await loadDistricts(props.modelValue.city_code)
  }
  if (props.modelValue.district_code) {
    await loadVillages(props.modelValue.district_code)
  }
})
</script>

<template>
  <div class="space-y-3">
    <div class="flex items-center justify-between">
      <p class="text-sm font-medium text-gray-700">Alamat wilayah</p>
      <button
        type="button"
        class="text-xs font-medium text-primary-600 hover:text-primary-700"
        @click="toggleManual"
      >
        {{ manualMode ? 'Pakai pilihan wilayah' : 'Isi manual' }}
      </button>
    </div>

    <p v-if="loadError" class="text-xs text-amber-600">{{ loadError }}</p>

    <div v-if="!manualMode" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <BaseSelect
        :model-value="modelValue.province_code"
        label="Provinsi"
        placeholder="Pilih provinsi"
        :options="provinceOptions"
        :disabled="disabled || loadingProvinces"
        @update:model-value="onProvinceChange"
      />
      <BaseSelect
        :model-value="modelValue.city_code"
        label="Kota/kabupaten"
        placeholder="Pilih kota/kabupaten"
        :options="cityOptions"
        :disabled="disabled || !modelValue.province_code || loadingCities"
        @update:model-value="onCityChange"
      />
      <BaseSelect
        :model-value="modelValue.district_code"
        label="Kecamatan"
        placeholder="Pilih kecamatan"
        :options="districtOptions"
        :disabled="disabled || !modelValue.city_code || loadingDistricts"
        @update:model-value="onDistrictChange"
      />
      <BaseSelect
        :model-value="modelValue.village_code"
        label="Kelurahan/desa"
        placeholder="Pilih kelurahan/desa"
        :options="villageOptions"
        :disabled="disabled || !modelValue.district_code || loadingVillages"
        @update:model-value="onVillageChange"
      />
    </div>

    <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <BaseInput
        :model-value="modelValue.province_name"
        label="Provinsi"
        placeholder="Contoh: Jawa Barat"
        :disabled="disabled"
        @update:model-value="(value) => patch({ province_name: String(value), province_code: '' })"
      />
      <BaseInput
        :model-value="modelValue.city_name"
        label="Kota/kabupaten"
        placeholder="Contoh: Kota Bandung"
        :disabled="disabled"
        @update:model-value="(value) => patch({ city_name: String(value), city_code: '' })"
      />
      <BaseInput
        :model-value="modelValue.district_name"
        label="Kecamatan"
        placeholder="Contoh: Coblong"
        :disabled="disabled"
        @update:model-value="(value) => patch({ district_name: String(value), district_code: '' })"
      />
      <BaseInput
        :model-value="modelValue.village_name"
        label="Kelurahan/desa"
        placeholder="Contoh: Dago"
        :disabled="disabled"
        @update:model-value="(value) => patch({ village_name: String(value), village_code: '' })"
      />
    </div>

    <p v-if="loadingProvinces" class="text-xs text-gray-500">Memuat data wilayah...</p>
  </div>
</template>
