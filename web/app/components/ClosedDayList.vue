<script setup lang="ts">
import type { ClosedDay } from '~/types/api'
import { formatDayWithYear } from '~/utils/closedDays'

defineProps<{ days: ClosedDay[], canEdit: boolean, busy: boolean }>()
const emit = defineEmits<{ open: [day: ClosedDay] }>()
</script>

<template>
  <ul class="days">
    <li
      v-for="closed in days"
      :key="closed.day"
    >
      <strong>{{ formatDayWithYear(closed.day) }}</strong>
      <span class="name">{{ closed.name }}</span>
      <button
        v-if="canEdit"
        :id="`open-${closed.day}`"
        class="button small"
        type="button"
        :disabled="busy"
        :aria-label="`Open the workshop on ${formatDayWithYear(closed.day)}`"
        @click="emit('open', closed)"
      >
        Open again
      </button>
    </li>
  </ul>
</template>

<style scoped>
.days li {
  display: grid;
  min-height: 44px;
  align-items: center;
  border-top: 1px solid var(--line);
  gap: 4px 16px;
  grid-template-columns: 150px minmax(0, 1fr) auto;
}

.name {
  overflow-wrap: anywhere;
}

@media (max-width: 760px) {
  .days li {
    grid-template-columns: 130px minmax(0, 1fr) auto;
  }
}
</style>
