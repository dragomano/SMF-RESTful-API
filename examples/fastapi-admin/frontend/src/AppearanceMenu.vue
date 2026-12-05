<script setup>
import PanelIcon from './PanelIcon.vue'
import { accents, themeModes } from './appearance'

defineProps({
  mode: { type: String, required: true },
  accent: { type: String, required: true },
  t: { type: Function, required: true },
})
const emit = defineEmits(['update:mode', 'update:accent'])

function closeMenu(event) {
  const menu = event.currentTarget
  if (!menu.open) return
  menu.open = false
  menu.querySelector('summary').focus()
}
</script>

<template>
  <details class="appearance" @keydown.esc.stop="closeMenu">
    <summary class="quiet" :aria-label="t('Appearance')">
      <PanelIcon name="appearance"/>
      <span>{{ t('Appearance') }}</span>
    </summary>
    <div class="appearance-options">
      <label class="theme-select">
        {{ t('Theme') }}
        <select :value="mode" @change="emit('update:mode', $event.target.value)">
          <option v-for="(label, value) in themeModes" :key="value" :value="value">{{ t(label) }}</option>
        </select>
      </label>
      <fieldset class="accent-options">
        <legend>{{ t('Accent color') }}</legend>
        <div class="accent-swatches">
          <button v-for="color in accents" :key="color.value" type="button" class="accent-swatch"
            :style="{ '--swatch': color.value }" :aria-pressed="color.value === accent"
            :aria-label="t(color.name)" :title="t(color.name)" @click="emit('update:accent', color.value)">
          </button>
        </div>
        <label class="custom-accent">
          {{ t('Custom accent') }}
          <input type="color" :value="accent" @input="emit('update:accent', $event.target.value)">
        </label>
      </fieldset>
    </div>
  </details>
</template>
