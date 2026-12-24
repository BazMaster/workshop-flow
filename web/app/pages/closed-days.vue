<script setup lang="ts">
import type { ClosedDay, ClosedDays } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'
import { describeClosedDayChange, openedText } from '~/utils/closedDays'
import { formatMoment } from '~/utils/calendar'

useHead({ title: 'Closed days · Workshop Flow' })

const { today, timeZone } = useWorkshop()
const { refreshCalendar } = useOrders()
const { calendarChanges } = useLive()
const { showNotice } = useNotice()

const list = ref<ClosedDays | null>(null)
const loadProblem = ref<string | null>(null)
const problem = ref<string | null>(null)
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)

const from = ref('')
const to = ref('')
const name = ref('')

const coming = computed(() => list.value?.days.filter(({ day }) => day >= today.value) ?? [])
const past = computed(() => list.value?.days.filter(({ day }) => day < today.value).reverse() ?? [])

/** Answers can arrive in any order. The newest change has the highest id, so an older list is dropped. */
function accept(answer: ClosedDays) {
  if ((answer.changes[0]?.id ?? 0) >= (list.value?.changes[0]?.id ?? 0)) list.value = answer
}

async function load() {
  const result = await useApi().get<{ data: ClosedDays }>('/api/closed-days')
  if (result.ok) accept(result.data.data)
  loadProblem.value = result.ok ? null : result.message
}
// Also when another manager changes the list.
watch(calendarChanges, load)
onMounted(load)

/** Most breaks are one day, so the last day follows the first one until it is set. */
watch(from, (now, before) => {
  if (!to.value || to.value === before || to.value < now) to.value = now
})

async function save(request: Promise<ApiResult<{ data: ClosedDays }>>, done: string): Promise<boolean> {
  busy.value = true
  problem.value = null
  errors.value = {}
  const result = await request
  busy.value = false
  if (result.ok) {
    accept(result.data.data)
    showNotice(done)
    void refreshCalendar()
    return true
  }
  if (result.kind === 'not_found') await load()
  if (result.kind === 'invalid') errors.value = result.errors
  problem.value = result.message
  return false
}

async function close() {
  const body = { from: from.value, to: to.value, name: name.value.trim() || null }
  if (await save(useApi().post('/api/closed-days', body), 'Closed. The dates of the orders are calculated again.')) {
    from.value = ''
    to.value = ''
    name.value = ''
  }
}

async function open({ day }: ClosedDay) {
  const shown = coming.value.some(closed => closed.day === day) ? coming.value : past.value
  const next = shown[shown.findIndex(closed => closed.day === day) + 1]
  if (!await save(useApi().delete(`/api/closed-days/${day}`), openedText(day))) return
  // The pressed button is gone. The focus goes to the next day, so a whole break can be opened with a keyboard.
  await nextTick()
  document.getElementById(next ? `open-${next.day}` : 'coming-title')?.focus()
}
</script>

<template>
  <main class="page">
    <div>
      <h1>Closed days</h1>
      <p class="hint">
        The workshop is always closed on Saturday and Sunday. A closed day moves the dates of all orders.
      </p>
    </div>

    <p
      v-if="problem || loadProblem"
      class="message error"
      role="alert"
    >
      {{ problem ?? loadProblem }}
      <button
        v-if="!problem"
        class="button small"
        type="button"
        @click="load"
      >
        Try again
      </button>
    </p>
    <p v-if="!list && !loadProblem">
      Loading the closed days
    </p>

    <template v-if="list">
      <form
        v-if="list.can.edit"
        class="add"
        aria-label="Close the workshop"
        @submit.prevent="close"
      >
        <div class="field">
          <label for="closed-from">First day</label>
          <input
            id="closed-from"
            v-model="from"
            class="input"
            type="date"
            required
            :aria-invalid="!!errors.from"
            :aria-describedby="errors.from ? 'closed-from-error' : undefined"
          >
          <p
            v-if="errors.from"
            id="closed-from-error"
            class="error-text"
          >
            {{ errors.from.join(' ') }}
          </p>
        </div>
        <div class="field">
          <label for="closed-to">Last day</label>
          <input
            id="closed-to"
            v-model="to"
            class="input"
            type="date"
            :min="from"
            required
            :aria-invalid="!!errors.to"
            :aria-describedby="errors.to ? 'closed-to-error' : undefined"
          >
          <p
            v-if="errors.to"
            id="closed-to-error"
            class="error-text"
          >
            {{ errors.to.join(' ') }}
          </p>
        </div>
        <div class="field name">
          <label for="closed-name">Name, if you like</label>
          <input
            id="closed-name"
            v-model="name"
            class="input"
            maxlength="120"
            placeholder="Summer break"
          >
        </div>
        <button
          class="button primary"
          :disabled="busy"
        >
          Close these days
        </button>
      </form>

      <section aria-labelledby="coming-title">
        <h2
          id="coming-title"
          tabindex="-1"
        >
          Coming
        </h2>
        <p
          v-if="coming.length === 0"
          class="hint"
        >
          No closed days are planned.
        </p>
        <ClosedDayList
          :days="coming"
          :can-edit="list.can.edit"
          :busy="busy"
          @open="open"
        />
      </section>

      <details v-if="past.length > 0">
        <summary>Past closed days ({{ past.length }})</summary>
        <ClosedDayList
          :days="past"
          :can-edit="list.can.edit"
          :busy="busy"
          @open="open"
        />
      </details>

      <section
        v-if="list.changes.length > 0"
        aria-labelledby="changes-title"
      >
        <h2 id="changes-title">
          Latest changes
        </h2>
        <ul class="changes">
          <li
            v-for="change in list.changes"
            :key="change.id"
          >
            <time
              class="hint"
              :datetime="change.createdAt"
            >{{ formatMoment(change.createdAt, timeZone) }}</time>
            {{ describeClosedDayChange(change) }}
          </li>
        </ul>
      </section>
    </template>
  </main>
</template>

<style scoped>
.page {
  display: grid;
  align-content: start;
  gap: 24px;
  grid-template-columns: minmax(0, 1fr);
}

.add {
  display: grid;
  align-items: start;
  padding: 16px;
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface);
  gap: 12px;
  grid-template-columns: 170px 170px minmax(0, 1fr) auto;
}

/* In line with the fields, whose labels are above them. */
.add .button {
  margin-top: 24px;
}

section {
  display: grid;
  gap: 8px;
}

summary {
  cursor: pointer;
  font-weight: 600;
}

.changes li {
  padding: 6px 0;
  border-top: 1px solid var(--line);
  overflow-wrap: anywhere;
}

.changes time {
  display: inline-block;
  min-width: 110px;
}

@media (max-width: 760px) {
  .add {
    grid-template-columns: minmax(0, 1fr);
  }

  .add .button {
    margin-top: 0;
  }
}
</style>
