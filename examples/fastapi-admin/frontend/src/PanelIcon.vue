<script setup>
defineProps({ name: { type: String, required: true } })

const paths = {
  orbit: 'M12 5a7 7 0 1 1-7 7 7 7 0 0 1 7-7ZM5.2 9.8C2.8 12 2 14 2.8 15.3c1.4 2.2 6.6 1.4 11.7-1.6s8.2-7.1 6.8-9.3c-.8-1.3-2.8-1.3-5-.8',
  overview: 'M3.5 3.5h7v7h-7zM13.5 3.5h7v7h-7zM3.5 13.5h7v7h-7zM13.5 13.5h7v7h-7z',
  categories: 'M3 7.5h7l2 2h9v9.5H3zM3 7.5V5h7l2 2h9v2.5',
  boards: 'M4 5h16v6H4zM4 14h16v5H4zM7 8h.1M7 16.5h.1',
  topics: 'M4 5h16v11h-8l-4 3v-3H4zM8 9h8M8 12h5',
  members: 'M16 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM5 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1',
  groups: 'M8 13a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7Zm8-7a3.5 3.5 0 0 1 0 7M2.5 20v-1a3.5 3.5 0 0 1 3.5-3.5h4a3.5 3.5 0 0 1 3.5 3.5v1m4-4.5a3.5 3.5 0 0 1 4 3.5v1',
  external: 'M8 16 17 7m-7 0h7v7',
  appearance: 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17Zm0 0v17m3-4a5 5 0 0 0 0-9',
}
</script>

<template>
  <svg class="panel-icon" width="18" height="18" viewBox="0 0 24 24" fill="none"
    stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path :d="paths[name]"/>
  </svg>
</template>
