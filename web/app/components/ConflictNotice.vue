<script setup lang="ts">
import type { HistoryEntry } from '~/types/api'

/** Tells who changed what since the version the person was looking at. */
defineProps<{ changes: HistoryEntry[], advice: string }>()
</script>

<template>
  <div
    class="message warning conflict"
    role="alert"
  >
    <strong>This order was changed in the meantime. Your action was not saved.</strong>
    <HistoryList
      :entries="changes"
      compact
    />
    <p>{{ advice }}</p>
    <slot />
  </div>
</template>

<style scoped>
.conflict {
  display: grid;
  gap: 8px;
}
</style>
