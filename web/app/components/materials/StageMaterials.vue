<script setup lang="ts">
import type { Order, Stage } from '~/types/api'
import { comingText, hereText, materialsOf, waitText } from '~/utils/materials'

/** One line about the materials of a stage, with the list behind it. A stage without materials looks as if there were no module. */
const props = defineProps<{ order: Order, stage: Stage, large?: boolean }>()

const { today, holidays } = useWorkshop()

const items = computed(() => materialsOf(props.stage))
const wait = computed(() => waitText(props.stage, today.value, holidays.value))
const adding = ref(false)
const add = useTemplateRef<HTMLButtonElement>('add')

async function close() {
  adding.value = false
  await nextTick()
  add.value?.focus()
}
</script>

<template>
  <div
    v-if="stage.materials && (items.length > 0 || stage.materials.can.change)"
    class="materials"
    :class="{ empty: items.length === 0 && !adding }"
  >
    <details v-if="items.length > 0">
      <summary>
        <span>Materials: {{ hereText(stage) }}<template v-if="comingText(stage, today)">. <strong v-if="wait">{{ wait }}</strong><template v-else>{{ comingText(stage, today) }}</template></template></span>
      </summary>
      <ul>
        <MaterialRow
          v-for="material in items"
          :key="material.id"
          :order="order"
          :material="material"
          :can="stage.materials.can"
          :large="large"
        />
      </ul>
      <button
        v-if="stage.materials.can.change && !adding"
        ref="add"
        class="button"
        type="button"
        @click="adding = true"
      >
        <AppIcon name="plus" />Add materials
      </button>
      <AddMaterials
        v-if="adding && stage.materials.can.change"
        :order="order"
        :stage="stage"
        @close="close"
      />
    </details>
    <template v-else>
      <button
        v-if="!adding"
        ref="add"
        class="button quiet small"
        type="button"
        @click="adding = true"
      >
        <AppIcon name="plus" />Materials<span class="visually-hidden"> for {{ stage.name }}</span>
      </button>
      <AddMaterials
        v-else
        :order="order"
        :stage="stage"
        @close="close"
      />
    </template>
  </div>
</template>

<style scoped>
.materials {
  grid-column: 1 / -1;
}

/* At the end of the row, so that a stage without materials is not higher. */
.materials.empty {
  color: var(--ink-soft);
  grid-column: auto;
  justify-self: end;
}

.materials.empty .button {
  margin: -5px 0;
}

summary {
  padding: 4px 0;
  cursor: pointer;
}

details[open] {
  padding-bottom: 8px;
}

details > .button,
details > form {
  margin-top: 8px;
}

/* The same width at which the rows of the order page get two columns. */
@media (max-width: 960px) {
  .materials.empty {
    grid-column: 1 / -1;
    justify-self: start;
  }

  .materials.empty .button {
    margin: 0 0 0 -10px;
  }
}

@media (max-width: 760px) {
  summary {
    padding: 11px 0;
  }
}
</style>
