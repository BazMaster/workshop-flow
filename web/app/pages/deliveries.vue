<script setup lang="ts">
import { amountText, arrivedToday, deliveriesOf, deliveryGroups, stateText, supplierList, type Delivery } from '~/utils/materials'
import { formatDayLong } from '~/utils/calendar'

definePageMeta({ needsMaterials: true })
useHead({ title: 'Deliveries · Workshop Flow' })

const { orders, lists, loadList } = useOrders()
const { today } = useWorkshop()
const { showNotice } = useNotice()
const materials = useMaterials()
const { busy, problem, conflict, attempt, clear } = useAttempt()

onMounted(() => loadList('active'))

const status = computed(() => lists.value.active)
const rows = computed(() => deliveriesOf(Object.values(orders.value)))
const groups = computed(() => deliveryGroups(rows.value, today.value))
const arrived = computed(() => arrivedToday(Object.values(orders.value), today.value))

const chosenIds = ref<number[]>([])
/** Something may arrive or disappear while it is selected. */
const chosen = computed(() => rows.value.filter(({ material }) => chosenIds.value.includes(material.id)))
const chosenKey = computed(() => chosen.value.map(({ material }) => material.id).join())
const settingDate = ref(false)
/** For a browser that does not let the page use the clipboard. */
const listToCopy = ref<string | null>(null)

const mayArrive = (row: Delivery) => row.stage.materials?.can.arrive ?? false
const maySetDate = computed(() => rows.value.some(({ stage }) => stage.materials?.can.setDate))
const foreign = computed(() => chosen.value.filter(row => !mayArrive(row)))

watch(chosenKey, () => {
  listToCopy.value = null
  if (chosen.value.length === 0) settingDate.value = false
})

const allChosen = (group: Delivery[]) => group.every(({ material }) => chosenIds.value.includes(material.id))

function chooseAll(group: Delivery[]) {
  const ids = group.map(({ material }) => material.id)
  chosenIds.value = allChosen(group)
    ? chosenIds.value.filter(id => !ids.includes(id))
    : [...new Set([...chosenIds.value, ...ids])]
}

function reset() {
  chosenIds.value = []
  settingDate.value = false
  clear()
}

async function markArrived() {
  if (await attempt(() => materials.arrive(chosen.value, true))) reset()
}

const undo = (row: Delivery) => attempt(() => materials.arrive([row], false))

async function copy() {
  const text = supplierList(chosen.value)
  try {
    await navigator.clipboard.writeText(text)
    showNotice('The list is copied. Paste it into your letter.')
  }
  catch {
    listToCopy.value = text
  }
}
</script>

<template>
  <main class="page">
    <div>
      <h1>Deliveries</h1>
      <p class="hint">
        What the active orders still wait for. Select what came in one delivery and mark it at once.
      </p>
    </div>

    <p
      v-if="status?.error"
      class="message error"
      role="alert"
    >
      {{ status.error }}
      <button
        class="button small"
        type="button"
        @click="loadList('active')"
      >
        Try again
      </button>
    </p>
    <p v-if="!status?.loaded && status?.loading">
      Loading the deliveries
    </p>
    <div
      v-else-if="status?.loaded && rows.length === 0"
      class="empty"
    >
      <h2>Nothing is on its way</h2>
      <p>Materials are added to a stage on the page of its order.</p>
    </div>

    <section
      v-for="group in groups"
      :key="group.name"
      :aria-labelledby="`group-${group.name}`"
    >
      <div class="group-top">
        <h2
          :id="`group-${group.name}`"
          :class="group.name"
        >
          <AppIcon :name="group.name === 'late' ? 'late' : group.name === 'no_date' ? 'question' : 'box'" />
          {{ group.title }} ({{ group.rows.length }})
        </h2>
        <button
          v-if="group.rows.length > 1"
          class="button quiet small"
          type="button"
          @click="chooseAll(group.rows)"
        >
          {{ allChosen(group.rows) ? 'Select none' : 'Select all' }}<span class="visually-hidden"> {{ group.title }}</span>
        </button>
      </div>
      <ul class="rows">
        <li
          v-for="row in group.rows"
          :key="row.material.id"
          :class="{ chosen: chosenIds.includes(row.material.id) }"
        >
          <label>
            <input
              v-model="chosenIds"
              type="checkbox"
              :value="row.material.id"
            >
            <span class="name"><strong>{{ row.material.name }}</strong> {{ amountText(row.material) }}<span class="visually-hidden">, {{ row.order.number }}</span></span>
          </label>
          <p class="for">
            <NuxtLink :to="`/orders/${row.order.id}`">
              {{ row.order.number }} {{ row.order.title }}
            </NuxtLink>
            <span class="hint">{{ row.stage.name }}<template v-if="row.stage.status === 'todo' && row.stage.start">, starts {{ formatDayLong(row.stage.start) }}</template><template v-else-if="row.stage.status !== 'todo'">, already started</template></span>
          </p>
          <p
            class="state"
            :class="row.material.state"
          >
            {{ stateText(row.material, today) }}
          </p>
        </li>
      </ul>
    </section>

    <section
      v-if="arrived.length > 0"
      aria-labelledby="group-arrived"
    >
      <h2 id="group-arrived">
        <AppIcon name="check" />
        Arrived today ({{ arrived.length }})
      </h2>
      <ul class="rows">
        <li
          v-for="row in arrived"
          :key="row.material.id"
        >
          <p class="name">
            <strong>{{ row.material.name }}</strong> {{ amountText(row.material) }}
          </p>
          <p class="for">
            <NuxtLink :to="`/orders/${row.order.id}`">
              {{ row.order.number }} {{ row.order.title }}
            </NuxtLink>
            <span class="hint">{{ row.stage.name }}</span>
          </p>
          <button
            v-if="mayArrive(row)"
            class="button"
            type="button"
            :disabled="busy"
            @click="undo(row)"
          >
            Undo<span class="visually-hidden"> {{ row.material.name }}, {{ row.order.number }}</span>
          </button>
        </li>
      </ul>
    </section>

    <div
      v-if="chosen.length > 0 || conflict || problem"
      class="bar"
      role="region"
      aria-label="Selected materials"
    >
      <ConflictNotice
        v-if="conflict"
        :changes="conflict.changes"
        :advice="`This is about ${conflict.order.number}. Nothing in your selection was marked. Check it, then press again if it is still right.`"
      />
      <p
        v-if="problem"
        class="message error"
        role="alert"
      >
        {{ problem }}
      </p>
      <p
        v-if="foreign.length > 0"
        class="hint"
      >
        {{ foreign[0]?.stage.name }} belongs to another team. You can mark the materials of your own team.
      </p>
      <ExpectedDate
        v-if="settingDate"
        :key="chosenKey"
        :selected="chosen"
        @saved="reset"
        @cancel="settingDate = false"
      />
      <div
        v-if="!settingDate"
        class="actions"
      >
        <strong role="status">{{ chosen.length }} selected</strong>
        <button
          class="button primary"
          type="button"
          :disabled="busy || chosen.length === 0 || foreign.length > 0"
          @click="markArrived"
        >
          Arrived
        </button>
        <button
          v-if="maySetDate"
          class="button"
          type="button"
          :disabled="chosen.length === 0"
          @click="clear(); settingDate = true"
        >
          Set the date
        </button>
        <button
          class="button"
          type="button"
          :disabled="chosen.length === 0"
          @click="copy"
        >
          Copy the list
        </button>
        <button
          class="button quiet"
          type="button"
          @click="reset"
        >
          Cancel
        </button>
      </div>
      <div
        v-if="listToCopy !== null"
        class="field"
      >
        <label for="list-to-copy">This browser does not let the page copy. Copy the text from here.</label>
        <textarea
          id="list-to-copy"
          class="input"
          readonly
          rows="5"
          :value="listToCopy"
          @focus="($event.target as HTMLTextAreaElement).select()"
        />
      </div>
    </div>
  </main>
</template>

<style scoped>
.page {
  display: grid;
  align-content: start;
  gap: 22px;
}

section {
  display: grid;
  gap: 6px;
}

h2 {
  display: flex;
  align-items: center;
  gap: 6px;
}

h2.late,
.state.late {
  color: var(--late);
  font-weight: 650;
}

h2.no_date,
.state.no_date {
  color: var(--warn);
  font-weight: 600;
}

.group-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.rows {
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface);
}

.rows li {
  display: grid;
  align-items: center;
  padding: 6px 14px;
  gap: 4px 16px;
  grid-template-columns: minmax(0, 1.2fr) minmax(0, 1.4fr) 190px;
}

.rows li + li {
  border-top: 1px solid var(--line);
}

.rows .chosen {
  background: var(--shade);
}

.rows label {
  display: flex;
  min-height: 40px;
  align-items: center;
  cursor: pointer;
  gap: 10px;
}

.rows input {
  width: 19px;
  height: 19px;
  flex: none;
  accent-color: var(--ink);
}

.name,
.for {
  overflow-wrap: anywhere;
}

.for {
  display: grid;
}

.rows .button {
  justify-self: end;
}

.bar {
  position: sticky;
  z-index: 2;
  bottom: 0;
  display: grid;
  overflow-y: auto;
  max-height: 75dvh;
  padding: 12px 14px;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius) var(--radius) 0 0;
  background: var(--surface-raised);
  box-shadow: 0 -4px 14px rgb(0 0 0 / 12%);
  gap: 10px;
}

.empty {
  display: grid;
  padding: 40px 20px;
  gap: 8px;
  justify-items: center;
  text-align: center;
}

@media (max-width: 760px) {
  .rows li {
    padding: 8px 12px;
    grid-template-columns: minmax(0, 1fr);
  }

  .rows label {
    min-height: 44px;
  }

  .rows input {
    width: 22px;
    height: 22px;
  }

  .rows .for,
  .rows .state {
    padding-left: 32px;
  }

  .rows .button {
    justify-self: start;
  }

  .group-top .button {
    min-height: 44px;
  }
}
</style>
