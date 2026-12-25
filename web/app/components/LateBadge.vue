<script setup lang="ts">
import type { Order } from '~/types/api'
import { isLate, lateText } from '~/utils/orders'

defineProps<{ order: Order }>()
</script>

<template>
  <span
    v-if="order.forecast"
    class="badges"
  >
    <span
      class="badge"
      :class="{ late: isLate(order) }"
    >
      <AppIcon :name="isLate(order) ? 'late' : 'check'" />
      {{ lateText(order) }}
    </span>
    <span
      v-if="!order.forecastConfirmed"
      class="badge unconfirmed"
      title="A material has no delivery date, so the finish may move"
    >
      <AppIcon name="question" />
      Not confirmed
    </span>
  </span>
</template>

<style scoped>
.badges {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 2px 10px;
}

.badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: var(--ink-soft);
  font-size: 12px;
  white-space: nowrap;
}

.late {
  padding: 1px 6px;
  border-radius: 3px;
  background: var(--late-wash);
  color: var(--late);
  font-weight: 650;
}

.unconfirmed {
  color: var(--warn);
  font-weight: 600;
}
</style>
