<script setup lang="ts">
import type { Selected } from '~/composables/useMaterials'
import { formatDayLong, isClosed, openDayFrom } from '~/utils/calendar'
import { consequenceText, quickDays, type DateConsequence } from '~/utils/materials'

/** Asks when the materials come, and shows what the answer does to the orders before it is saved. */
const props = defineProps<{ selected: Selected[] }>()
const emit = defineEmits<{ saved: [], cancel: [] }>()

const id = useId()
const materials = useMaterials()
const { today, holidays } = useWorkshop()
const { busy, problem, conflict, attempt, clear } = useAttempt()

const first = props.selected[0]?.material.expectedOn ?? null
/** Undefined until the person chooses. Null means "not known". */
const day = ref<string | null | undefined>(props.selected.every(({ material }) => material.expectedOn === first) && first ? first : undefined)
const choices = computed(() => quickDays(today.value))

const consequences = ref<DateConsequence[]>([])
const consequenceProblem = ref<string | null>(null)
let request = 0

const versions = computed(() => props.selected.map(({ order }) => order.version).join())

watch([day, versions], async () => {
  const current = ++request
  consequences.value = []
  consequenceProblem.value = null
  if (day.value === undefined) return
  const result = await materials.preview(props.selected, day.value)
  // The person may have chosen another day in the meantime.
  if (current !== request) return
  if (result.ok) consequences.value = result.data.data
  else if (result.kind !== 'invalid') consequenceProblem.value = result.message
  else consequenceProblem.value = Object.values(result.errors).flat().join(' ') || result.message
}, { immediate: true })

const closedHint = computed(() => day.value && isClosed(day.value, holidays.value)
  ? `The workshop is closed on ${formatDayLong(day.value)}, so work can start on ${formatDayLong(openDayFrom(day.value, holidays.value))}.`
  : null)

/** An empty or half-typed date is no answer. "Not known" has its own button. */
function choose(value: string | null | undefined) {
  day.value = value
  clear()
}

async function save() {
  const value = day.value
  if (value === undefined) {
    problem.value = 'Choose a day, or “Not known”.'
    return
  }
  if (await attempt(() => materials.expect(props.selected, value))) emit('saved')
}
</script>

<template>
  <form
    class="date"
    @submit.prevent="save"
  >
    <div
      class="quick"
      role="group"
      aria-label="When does it come?"
    >
      <button
        v-for="choice in choices"
        :key="choice.label"
        class="button"
        type="button"
        :aria-pressed="day === choice.day"
        @click="choose(choice.day)"
      >
        {{ choice.label }}
      </button>
    </div>
    <div class="field">
      <label :for="id">The first day on which it can be used</label>
      <input
        :id="id"
        class="input"
        type="date"
        :min="today"
        :value="day ?? ''"
        @input="choose(($event.target as HTMLInputElement).value || undefined)"
      >
    </div>
    <div
      class="result"
      role="status"
    >
      <p v-if="closedHint">
        {{ closedHint }}
      </p>
      <p
        v-for="item in consequences"
        :key="item.orderId"
        :class="{ moves: item.finishBefore !== item.finishAfter }"
      >
        {{ consequenceText(item) }}
      </p>
      <p
        v-if="consequenceProblem"
        class="error-text"
      >
        {{ consequenceProblem }}
      </p>
    </div>
    <ConflictNotice
      v-if="conflict"
      :changes="conflict.changes"
      :advice="`This is about ${conflict.order.number}. No date was saved. Check it, then save again if it is still right.`"
    />
    <p
      v-if="problem"
      class="message error"
      role="alert"
    >
      {{ problem }}
    </p>
    <div class="actions">
      <button
        class="button primary"
        :disabled="busy"
      >
        Save the date
      </button>
      <button
        class="button quiet"
        type="button"
        @click="emit('cancel')"
      >
        Back
      </button>
    </div>
  </form>
</template>

<style scoped>
.date {
  display: grid;
  gap: 12px;
  max-width: 520px;
}

.quick {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.quick [aria-pressed='true'] {
  border-color: var(--ink);
  background: var(--ink);
  color: var(--on-ink);
}

.field .input {
  max-width: 200px;
}

.result {
  display: grid;
  min-height: 21px;
  gap: 2px;
}

.moves {
  font-weight: 650;
}
</style>
