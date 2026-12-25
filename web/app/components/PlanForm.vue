<script setup lang="ts">
import type { Conflict, HistoryEntry, Order, Plan, PlanStage } from '~/types/api'
import { takeLatest, type Difference } from '~/utils/conflict'
import { emptyPlan, emptyStage, moveStage, nextStageKey, noErrors, placeErrors, planFromOrder, removalProblem, stageLock } from '~/utils/plan'

/** The whole order form. `order` is the newest known copy, or null for a new order. */
const props = defineProps<{ order: Order | null }>()
const emit = defineEmits<{ saved: [order: Order] }>()

const { accept } = useOrders()
const { today } = useWorkshop()
const { user } = useSession()

/**
 * The order as it was when the form was filled. A live update changes `props.order`, but never
 * the form or this copy, so the server can tell that something happened in between.
 */
const base = shallowRef<Order | null>(props.order)
const plan = ref<Plan>(props.order ? planFromOrder(props.order) : emptyPlan(today.value))
const savedText = ref(JSON.stringify(plan.value))

const busy = ref(false)
const problem = ref<string | null>(null)
const errors = ref(noErrors())
const conflict = shallowRef<Pick<Conflict, 'order' | 'changes'> | null>(null)
const comparing = ref(false)

const changedMeanwhile = computed(() =>
  !conflict.value && !!base.value && !!props.order && props.order.version > base.value.version)
const isDirty = computed(() => JSON.stringify(plan.value) !== savedText.value)

const savedStage = (key: string) => base.value?.stages.find(stage => String(stage.id) === key)

function updateStage(index: number, stage: PlanStage) {
  plan.value.stages[index] = stage
}

function addStage() {
  const previous = plan.value.stages.at(-1)
  const stage = emptyStage(nextStageKey(plan.value))
  // Most work is a chain, so a new stage follows the last one until the person changes it.
  plan.value.stages.push({ ...stage, dependsOn: previous ? [previous.key] : [] })
}

function removeStage(key: string) {
  const { name = '', materials } = savedStage(key) ?? {}
  const count = materials?.items.length ?? 0
  if (count > 0 && !window.confirm(`Remove ${name}? Its list of materials (${count}) will be deleted too.`)) return
  plan.value.stages = plan.value.stages.filter(stage => stage.key !== key)
}

async function save() {
  // A copy, because the person can go on typing while the answer is on its way.
  const sent: Plan = JSON.parse(JSON.stringify(plan.value))
  busy.value = true
  problem.value = null
  errors.value = noErrors()
  const result = base.value
    ? await useApi().put<{ data: Order }>(`/api/orders/${base.value.id}`, { version: base.value.version, ...sent })
    : await useApi().post<{ data: Order }>('/api/orders', { ...sent })
  busy.value = false

  if (result.ok) {
    savedText.value = JSON.stringify(sent)
    accept(result.data.data)
    emit('saved', result.data.data)
  }
  else if (result.kind === 'conflict') {
    accept(result.conflict.order)
    showConflict(result.conflict.order, result.conflict.changes)
  }
  else if (result.kind === 'invalid') {
    errors.value = placeErrors(result.errors, sent)
    problem.value = 'The order was not saved. Correct the marked fields.'
    if (Object.keys(result.errors).length === 0) problem.value = result.message
  }
  else {
    problem.value = result.message
  }
}

function showConflict(order: Order, changes: HistoryEntry[]) {
  conflict.value = { order, changes }
  comparing.value = false
  void nextTick(() => window.scrollTo({ top: 0 }))
}

/** A live update came first: show the same choice without waiting for the save to fail. */
async function showChanges() {
  if (!props.order || !base.value) return
  const latest = props.order
  const since = base.value.version
  const result = await useApi().get<{ data: HistoryEntry[] }>(`/api/orders/${latest.id}/history`)
  if (result.ok) showConflict(latest, result.data.data.filter(entry => entry.orderVersion > since))
  else problem.value = result.message
}

function startOver() {
  const latest = conflict.value?.order
  if (!latest) return
  base.value = latest
  plan.value = planFromOrder(latest)
  savedText.value = JSON.stringify(plan.value)
  conflict.value = null
  problem.value = null
  errors.value = noErrors()
}

/** The text stays. Only now the form is about the latest version, so it can be saved. */
function keepMine() {
  if (!conflict.value) return
  base.value = conflict.value.order
  comparing.value = true
}

function takeLatestValue(difference: Difference) {
  if (conflict.value) plan.value = takeLatest(plan.value, planFromOrder(conflict.value.order), difference)
}

const LEAVE_QUESTION = 'Leave this page? The changes in the form are not saved.'
// Without a session the page cannot stay, so there is nothing to ask.
onBeforeRouteLeave(() => !user.value || !isDirty.value || window.confirm(LEAVE_QUESTION))

function warnBeforeUnload(event: BeforeUnloadEvent) {
  if (isDirty.value) event.preventDefault()
}
onMounted(() => window.addEventListener('beforeunload', warnBeforeUnload))
onUnmounted(() => window.removeEventListener('beforeunload', warnBeforeUnload))
</script>

<template>
  <form
    class="plan"
    @submit.prevent="save"
  >
    <PlanConflict
      v-if="conflict"
      :changes="conflict.changes"
      :mine="plan"
      :latest="planFromOrder(conflict.order)"
      :comparing="comparing"
      @start-over="startOver"
      @keep-mine="keepMine"
      @take-latest="takeLatestValue"
    />
    <div
      v-if="changedMeanwhile"
      class="message warning notice"
      role="status"
    >
      <span>Someone has just changed this order. Your form is kept as it is.</span>
      <button
        class="button small"
        type="button"
        @click="showChanges"
      >
        Show what changed
      </button>
    </div>
    <div
      v-if="problem"
      class="message error"
      role="alert"
    >
      <p>{{ problem }}</p>
      <p
        v-for="message in errors.general"
        :key="message"
      >
        {{ message }}
      </p>
    </div>

    <div class="fields">
      <div class="field wide">
        <label for="plan-title">Title</label>
        <input
          id="plan-title"
          v-model="plan.title"
          class="input"
          maxlength="200"
          required
          :aria-invalid="!!errors.fields.title"
        >
        <p
          v-if="errors.fields.title"
          class="error-text"
        >
          {{ errors.fields.title }}
        </p>
      </div>
      <div class="field wide">
        <label for="plan-customer">Customer</label>
        <input
          id="plan-customer"
          v-model="plan.customer"
          class="input"
          maxlength="200"
          required
          :aria-invalid="!!errors.fields.customer"
        >
        <p
          v-if="errors.fields.customer"
          class="error-text"
        >
          {{ errors.fields.customer }}
        </p>
      </div>
      <div class="field">
        <label for="plan-start">Start date</label>
        <input
          id="plan-start"
          v-model="plan.startDate"
          class="input"
          type="date"
          required
          :aria-invalid="!!errors.fields.startDate"
        >
        <p
          v-if="errors.fields.startDate"
          class="error-text"
        >
          {{ errors.fields.startDate }}
        </p>
      </div>
      <div class="field">
        <label for="plan-due">Due date</label>
        <input
          id="plan-due"
          v-model="plan.dueDate"
          class="input"
          type="date"
          required
          :aria-invalid="!!errors.fields.dueDate"
        >
        <p
          v-if="errors.fields.dueDate"
          class="error-text"
        >
          {{ errors.fields.dueDate }}
        </p>
      </div>
      <div class="field wide contact">
        <label for="plan-contact">Customer contact <span class="hint">person, phone, delivery address</span></label>
        <textarea
          id="plan-contact"
          class="input"
          rows="2"
          :value="plan.customerContact ?? ''"
          :aria-invalid="!!errors.fields.customerContact"
          @input="plan.customerContact = ($event.target as HTMLTextAreaElement).value || null"
        />
        <p
          v-if="errors.fields.customerContact"
          class="error-text"
        >
          {{ errors.fields.customerContact }}
        </p>
      </div>
      <div class="field wide">
        <label for="plan-note">Internal note <span class="hint">only managers see it</span></label>
        <textarea
          id="plan-note"
          class="input"
          rows="2"
          :value="plan.internalNote ?? ''"
          :aria-invalid="!!errors.fields.internalNote"
          @input="plan.internalNote = ($event.target as HTMLTextAreaElement).value || null"
        />
        <p
          v-if="errors.fields.internalNote"
          class="error-text"
        >
          {{ errors.fields.internalNote }}
        </p>
      </div>
    </div>

    <section aria-labelledby="stages-title">
      <h2 id="stages-title">
        Stages
      </h2>
      <p class="hint">
        Days are working days. A stage starts on the working day after everything it depends on is finished.
      </p>
      <div class="stages">
        <PlanStageRow
          v-for="(stage, index) in plan.stages"
          :key="stage.key"
          :model-value="stage"
          :position="index + 1"
          :is-first="index === 0"
          :is-last="index === plan.stages.length - 1"
          :others="plan.stages.filter(other => other.key !== stage.key)"
          :lock="stageLock(savedStage(stage.key))"
          :errors="errors.stages[stage.key] ?? {}"
          :removal-problem="removalProblem(plan, stage.key, savedStage(stage.key))"
          @update:model-value="updateStage(index, $event)"
          @move="plan.stages = moveStage(plan.stages, index, $event)"
          @remove="removeStage(stage.key)"
        />
      </div>
      <button
        class="button"
        type="button"
        @click="addStage"
      >
        <AppIcon name="plus" />Add a stage
      </button>
    </section>

    <div class="actions end">
      <button
        class="button primary"
        :disabled="busy || (conflict !== null && !comparing)"
      >
        {{ busy ? 'Saving' : base ? 'Save the plan' : 'Create the order' }}
      </button>
      <NuxtLink
        class="button quiet"
        :to="base ? `/orders/${base.id}` : '/'"
      >
        Cancel
      </NuxtLink>
      <span
        v-if="conflict && !comparing"
        class="hint"
      >Choose above what to do with the newer version first.</span>
    </div>
  </form>
</template>

<style scoped>
.plan {
  display: grid;
  gap: 24px;
  grid-template-columns: minmax(0, 1fr);
}

.notice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.fields {
  display: grid;
  gap: 16px;
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

.wide {
  grid-column: span 2;
}

.contact {
  grid-column: 1 / span 2;
}

.stages {
  margin: 12px 0;
  border-bottom: 1px solid var(--line);
}

.end {
  padding-top: 16px;
  border-top: 1px solid var(--line-strong);
}

@media (max-width: 760px) {
  .fields {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
