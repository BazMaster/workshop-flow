<script setup lang="ts">
const PATHS = {
  check: 'M3.5 8.5l3 3 6-7',
  late: 'M8 2.2L14.6 13.6H1.4L8 2.2zM8 6.4v3.4M8 11.6v.2',
  hold: 'M5.5 3.5v9M10.5 3.5v9',
  plus: 'M8 3v10M3 8h10',
  up: 'M8 13V3.5M4 7.5l4-4 4 4',
  down: 'M8 3v9.5M4 8.5l4 4 4-4',
  close: 'M4 4l8 8M12 4l-8 8',
  file: 'M4 1.8h5l3 3v9.4H4zM9 1.8v3h3',
  question: 'M5.4 5.6a2.6 2.6 0 115 .9c-.4 1-2.4 1.4-2.4 3M8 12.8v.2',
  box: 'M2.2 5l5.8-3 5.8 3v6L8 14l-5.8-3zM2.2 5L8 8l5.8-3M8 8v6',
  lock: 'M4 7.2h8v6.3H4zM5.6 7V5a2.4 2.4 0 014.8 0v2',
} as const

defineProps<{ name: keyof typeof PATHS }>()
</script>

<template>
  <svg
    class="icon"
    viewBox="0 0 16 16"
    width="14"
    height="14"
    aria-hidden="true"
  >
    <path
      :d="PATHS[name]"
      fill="none"
      stroke="currentColor"
      stroke-width="1.8"
      stroke-linecap="round"
      stroke-linejoin="round"
    />
  </svg>
</template>

<style scoped>
.icon {
  flex: none;
}
</style>
