<script setup lang="ts">
import type { Stage } from '~/types/api'
import { amountText, missingOf, stateText } from '~/utils/materials'

/** Asked before a stage starts while some of its materials are not marked as arrived. Starting is never forbidden. */
defineProps<{ stage: Stage, busy: boolean }>()
const emit = defineEmits<{ all: [], without: [], cancel: [] }>()

const { today } = useWorkshop()
</script>

<template>
  <div
    class="choice"
    role="group"
    :aria-label="`Start ${stage.name}`"
  >
    <h3>Not marked as arrived</h3>
    <ul>
      <li
        v-for="material in missingOf(stage)"
        :key="material.id"
      >
        <strong>{{ material.name }}</strong> {{ amountText(material) }}
        <span class="hint">{{ stateText(material, today) }}</span>
      </li>
    </ul>
    <div class="actions">
      <button
        class="button large primary"
        type="button"
        :disabled="busy"
        @click="emit('all')"
      >
        Everything is here, start
      </button>
      <button
        class="button large"
        type="button"
        :disabled="busy"
        @click="emit('without')"
      >
        Start without this
      </button>
      <button
        class="button large quiet"
        type="button"
        @click="emit('cancel')"
      >
        Back
      </button>
    </div>
    <p class="hint">
      “Start without this” is written into the history.
    </p>
  </div>
</template>

<style scoped>
.choice {
  display: grid;
  gap: 10px;
}

.choice li {
  overflow-wrap: anywhere;
}
</style>
