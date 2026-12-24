<script setup lang="ts">
import type { HistoryEntry } from '~/types/api'
import { formatMoment } from '~/utils/calendar'
import { describeEntry } from '~/utils/history'
import { ROLE_LABELS } from '~/utils/labels'

const { timeZone } = useWorkshop()
const props = defineProps<{ entries: HistoryEntry[], compact?: boolean }>()
const items = computed(() => props.entries.map(entry => ({ entry, text: describeEntry(entry) })))
</script>

<template>
  <ol
    class="history"
    :class="{ compact }"
  >
    <li
      v-for="{ entry, text } in items"
      :key="entry.id"
    >
      <p class="when">
        <time :datetime="entry.createdAt">{{ formatMoment(entry.createdAt, timeZone) }}</time>
        <span v-if="!compact"> · {{ ROLE_LABELS[entry.actor.role] }}</span>
      </p>
      <div>
        <p class="sentence">
          {{ text.sentence }}
        </p>
        <p
          v-for="detail in text.details"
          :key="detail"
          class="detail"
        >
          {{ detail }}
        </p>
        <p v-if="text.reason">
          “{{ text.reason }}”
        </p>
        <p
          v-if="text.forecast"
          class="forecast"
        >
          {{ text.forecast }}
        </p>
      </div>
    </li>
  </ol>
</template>

<style scoped>
.history li {
  display: grid;
  gap: 2px 16px;
  padding: 10px 0;
  border-top: 1px solid var(--line);
  grid-template-columns: 170px 1fr;
}

.history.compact li {
  padding: 4px 0;
  border: 0;
  grid-template-columns: 100px 1fr;
}

.when {
  color: var(--ink-soft);
  font-size: 13px;
}

.sentence,
.forecast {
  font-weight: 600;
}

.detail {
  overflow-wrap: anywhere;
}

@media (max-width: 760px) {
  .history li,
  .history.compact li {
    grid-template-columns: 1fr;
  }
}
</style>
