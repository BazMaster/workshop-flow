<script setup lang="ts">
import type { Material, Order, StageMaterials } from '~/types/api'
import { amountText, stateText } from '~/utils/materials'
import { draftProblem, MAX_NAME, MAX_UNIT, toItem } from '~/utils/materialList'

const props = defineProps<{ order: Order, material: Material, can: StageMaterials['can'], large: boolean }>()

const id = useId()
const materials = useMaterials()
const { today } = useWorkshop()
const { busy, problem, conflict, attempt, clear } = useAttempt()

const form = ref<'date' | 'edit' | null>(null)
const draft = ref({ name: '', quantity: '', unit: '' })
const wrong = computed(() => draftProblem({ ...draft.value, question: null, source: '' }))
const row = useTemplateRef<HTMLElement>('row')
const isHere = computed(() => props.material.state === 'arrived')

const ICONS = { arrived: 'check', late: 'late', expected: 'box', no_date: 'question' } as const

/** The pressed button disappears or comes back, so the focus follows the form. */
async function show(name: typeof form.value) {
  const closed = form.value
  form.value = name
  clear()
  if (name === 'edit') {
    draft.value = { name: props.material.name, quantity: props.material.quantity ?? '', unit: props.material.unit ?? '' }
  }
  await nextTick()
  row.value?.querySelector<HTMLElement>(name ? '.open button, .open input' : `[data-form="${closed}"]`)?.focus()
}

const mark = () => attempt(() => materials.arrive([{ order: props.order, material: props.material }], !isHere.value))

async function save() {
  if (wrong.value) return
  if (await attempt(() => materials.change(props.order, props.material, props.order.version, toItem(draft.value)))) await show(null)
}

const remove = () => attempt(() => materials.remove(props.order, props.material, props.order.version))
</script>

<template>
  <li
    ref="row"
    class="material"
    :class="[material.state, { large }]"
  >
    <div class="what">
      <p>
        <strong>{{ material.name }}</strong> {{ amountText(material) }}
      </p>
      <p class="state">
        <AppIcon :name="ICONS[material.state]" />{{ stateText(material, today) }}
      </p>
    </div>
    <div
      v-if="form === null"
      class="actions"
    >
      <button
        v-if="can.arrive"
        class="button"
        :class="{ large, primary: large && !isHere }"
        type="button"
        :disabled="busy"
        @click="mark"
      >
        {{ isHere ? 'Undo' : 'Arrived' }}<span class="visually-hidden"> {{ material.name }}</span>
      </button>
      <button
        v-if="can.setDate && !isHere"
        class="button"
        type="button"
        data-form="date"
        @click="show('date')"
      >
        {{ material.expectedOn ? 'Change the date' : 'Set the date' }}<span class="visually-hidden"> for {{ material.name }}</span>
      </button>
      <button
        v-if="can.change"
        class="button quiet"
        type="button"
        data-form="edit"
        @click="show('edit')"
      >
        Edit<span class="visually-hidden"> {{ material.name }}</span>
      </button>
    </div>

    <ExpectedDate
      v-if="form === 'date' && can.setDate"
      class="open"
      :selected="[{ order, material }]"
      @saved="show(null)"
      @cancel="show(null)"
    />
    <form
      v-else-if="form === 'edit' && can.change"
      class="open edit"
      @submit.prevent="save"
    >
      <div class="fields">
        <div class="field">
          <label :for="`${id}-name`">Name</label>
          <input
            :id="`${id}-name`"
            v-model="draft.name"
            class="input"
            :maxlength="MAX_NAME"
          >
        </div>
        <div class="field">
          <label :for="`${id}-quantity`">Quantity</label>
          <input
            :id="`${id}-quantity`"
            v-model="draft.quantity"
            class="input"
            inputmode="decimal"
            maxlength="12"
          >
        </div>
        <div class="field">
          <label :for="`${id}-unit`">Unit</label>
          <input
            :id="`${id}-unit`"
            v-model="draft.unit"
            class="input"
            :maxlength="MAX_UNIT"
          >
        </div>
      </div>
      <p
        v-if="wrong"
        class="error-text"
        role="alert"
      >
        {{ wrong }}
      </p>
      <div class="actions">
        <button
          class="button primary"
          :disabled="busy || !!wrong"
        >
          Save
        </button>
        <button
          class="button danger"
          type="button"
          :disabled="busy"
          @click="remove"
        >
          Remove from the list
        </button>
        <button
          class="button quiet"
          type="button"
          @click="show(null)"
        >
          Back
        </button>
      </div>
    </form>

    <ConflictNotice
      v-if="conflict"
      class="open"
      :changes="conflict.changes"
      advice="You see the newest state now. If your action is still right, press again."
    />
    <p
      v-if="problem"
      class="message error open"
      role="alert"
    >
      {{ problem }}
    </p>
  </li>
</template>

<style scoped>
.material {
  display: grid;
  align-items: center;
  padding: 8px 0;
  border-top: 1px solid var(--line);
  gap: 8px 16px;
  grid-template-columns: minmax(0, 1fr) auto;
}

.what {
  overflow-wrap: anywhere;
}

.state {
  display: flex;
  align-items: center;
  color: var(--ink-soft);
  gap: 5px;
}

.late .state {
  color: var(--late);
  font-weight: 650;
}

.no_date .state {
  color: var(--warn);
  font-weight: 600;
}

.open {
  grid-column: 1 / -1;
}

.edit {
  display: grid;
  gap: 10px;
}

.fields {
  display: grid;
  max-width: 560px;
  gap: 10px;
  grid-template-columns: minmax(0, 1fr) 100px 100px;
}

.large .button {
  min-width: 110px;
}

@media (max-width: 760px) {
  .material:not(.large) {
    grid-template-columns: minmax(0, 1fr);
  }

  .fields {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .fields .field:first-child {
    grid-column: 1 / -1;
  }
}
</style>
