<script setup lang="ts">
import type { Order, Stage } from '~/types/api'
import { formatDay } from '~/utils/calendar'
import { LOOK_LABELS, stageLook } from '~/utils/labels'

defineProps<{ orders: Order[] }>()

const doneCount = (order: Order) => order.stages.filter(stage => stage.status === 'done').length

/** What happens now: work in progress, or what can start when nobody works on the order. */
function currentStages(order: Order): Stage[] {
  const inProgress = order.stages.filter(stage => stage.status === 'in_progress')
  return inProgress.length > 0 ? inProgress : order.stages.filter(stage => stage.ready)
}
</script>

<template>
  <ul class="cards">
    <li
      v-for="order in orders"
      :key="order.id"
    >
      <NuxtLink :to="`/orders/${order.id}`">
        <span class="hint">{{ order.number }} · {{ order.customer }}</span>
        <strong class="title">{{ order.title }}</strong>
        <span
          class="progress"
          aria-hidden="true"
        >
          <i
            v-for="stage in order.stages"
            :key="stage.id"
            :class="[stageLook(stage), `team-${stage.team}`]"
          />
        </span>
        <span class="hint">{{ doneCount(order) }} of {{ order.stages.length }} stages done</span>
        <span
          v-for="stage in currentStages(order)"
          :key="stage.id"
          class="current"
        >
          <TeamLabel :team="stage.team" />
          <span>{{ stage.name }}, {{ LOOK_LABELS[stageLook(stage)].toLowerCase() }}</span>
        </span>
        <span
          v-if="order.forecast"
          class="dates"
        >
          <span>Due {{ formatDay(order.dueDate) }}</span>
          <strong>Forecast {{ formatDay(order.forecast.finish) }}</strong>
          <LateBadge :order="order" />
        </span>
        <span v-else>Cancelled: {{ order.cancelReason }}</span>
      </NuxtLink>
    </li>
  </ul>
</template>

<style scoped>
.cards {
  border-top: 1px solid var(--line-strong);
}

.cards a {
  display: grid;
  gap: 6px;
  padding: 14px;
  border-bottom: 1px solid var(--line-strong);
  background: var(--surface);
  text-decoration: none;
}

.title {
  font-size: 16px;
}

.progress {
  display: flex;
  gap: 3px;
}

.progress i {
  height: 8px;
  flex: 1;
  border: 1.5px solid var(--team);
  border-radius: 2px;
}

.progress .done,
.progress .in_progress {
  background: var(--team);
}

.progress .done {
  opacity: 0.4;
}

.progress .waiting {
  opacity: 0.55;
}

.current,
.dates {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
}
</style>
