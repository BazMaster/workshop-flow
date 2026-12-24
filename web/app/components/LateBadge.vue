<script setup lang="ts">
import type { Order } from '~/types/api'
import { isLate, lateText } from '~/utils/orders'

defineProps<{ order: Order }>()
</script>

<template>
  <span
    v-if="order.forecast"
    class="badge"
    :class="{ late: isLate(order) }"
  >
    <AppIcon :name="isLate(order) ? 'late' : 'check'" />
    {{ lateText(order) }}
  </span>
</template>

<style scoped>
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
</style>
