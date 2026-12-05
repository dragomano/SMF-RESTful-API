import { computed, onMounted, onUnmounted, ref, watch } from 'vue'

const storageKey = 'smf-fastapi-appearance'

export const themeModes = { system: 'System', dark: 'Dark', light: 'Light' }
export const accents = [
  { name: 'Cyan', value: '#66cbd7' },
  { name: 'Blue', value: '#699cf4' },
  { name: 'Violet', value: '#a387ed' },
  { name: 'Pink', value: '#dc8bb2' },
  { name: 'Amber', value: '#e6ab55' },
]

const isHexColor = value => typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value)

function luminance(channels) {
  const [red, green, blue] = channels.map(channel => {
    const value = channel / 255
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

function readableAccent(color, scheme) {
  const dark = scheme === 'dark'
  const base = color.slice(1).match(/../g).map(channel => Number.parseInt(channel, 16))
  const surface = luminance(dark ? [36, 54, 80] : [220, 232, 244])
  const target = dark ? 255 : 0
  for (let step = 0; step <= 20; step++) {
    const channels = base.map(channel => Math.round(channel + (target - channel) * step / 20))
    const lightness = luminance(channels)
    const contrast = dark ? (lightness + 0.05) / (surface + 0.05) : (surface + 0.05) / (lightness + 0.05)
    if (contrast >= 4.5) return '#' + channels.map(channel => channel.toString(16).padStart(2, '0')).join('')
  }
  return dark ? '#ffffff' : '#000000'
}

export function useAppearance() {
  let saved
  try {
    saved = JSON.parse(localStorage.getItem(storageKey))
  } catch {
    // Browser storage may be disabled or contain an older format.
  }
  const mode = ref(Object.hasOwn(themeModes, saved?.mode) ? saved.mode : 'system')
  const accent = ref(isHexColor(saved?.accent) ? saved.accent.toLowerCase() : accents[0].value)
  const media = window.matchMedia('(prefers-color-scheme: dark)')
  const systemDark = ref(media.matches)
  const scheme = computed(() => mode.value === 'system' ? (systemDark.value ? 'dark' : 'light') : mode.value)
  const accentColor = computed(() => readableAccent(accent.value, scheme.value))

  const syncSystem = event => { systemDark.value = event.matches }
  onMounted(() => media.addEventListener('change', syncSystem))
  onUnmounted(() => media.removeEventListener('change', syncSystem))

  watch([mode, accent], ([mode, accent]) => {
    try {
      localStorage.setItem(storageKey, JSON.stringify({ mode, accent }))
    } catch {
      // The settings remain active for this page.
    }
  })

  watch([scheme, accentColor], ([scheme, color]) => {
    const root = document.documentElement
    root.dataset.theme = scheme
    root.style.setProperty('--accent', color)
    root.style.setProperty('--accent-border', color + '55')
    root.style.setProperty('--accent-surface', color + '24')
    document.querySelector('meta[name="theme-color"]').content = scheme === 'dark' ? '#0b1220' : '#edf3fc'
  }, { immediate: true })

  return { mode, accent, scheme, accentColor }
}
