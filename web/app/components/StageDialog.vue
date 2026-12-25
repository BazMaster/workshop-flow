<script setup lang="ts">
import type { HistoryEntry, Order } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'
import { addDays, formatDayLong, formatSpan } from '~/utils/calendar'
import { countDays, LOOK_LABELS, movedText, stageLook } from '~/utils/labels'
import { hereText, materialsOf, missingOf, waitText } from '~/utils/materials'
import { MAX_DELAY_DAYS, type StageProposal } from '~/utils/timeline'

const props = defineProps<{
  order: Order
  stageId: number
  /** Set when the dialog was opened by a drag or a key press: the form is open and filled in. */
  proposal: StageProposal | null
}>()
const emit = defineEmits<{ close: [] }>()

type FormName = 'start' | 'delay' | 'hold' | 'step_back' | 'dates'

const actions = useStageActions()
const materials = useMaterials()
const { today, holidays } = useWorkshop()
const dialog = useTemplateRef<HTMLDialogElement>('dialog')
const id = useId()

const stage = computed(() => props.order.stages.find(item => item.id === props.stageId))
const waitsFor = computed(() => props.order.stages.filter(item => stage.value?.dependsOn.includes(item.id)))
const followedBy = computed(() => props.order.stages.filter(item => item.dependsOn.includes(props.stageId)))

/** The version the person saw when the dialog opened. A live update does not change it. */
const version = ref(props.order.version)
const changedMeanwhile = computed(() => props.order.version > version.value)

const form = ref<FormName | null>(props.proposal?.form ?? null)
const days = ref(props.proposal?.form === 'delay' ? props.proposal.days : Math.max(1, stage.value?.delayDays ?? 1))
const until = ref(props.proposal?.form === 'hold'
  ? props.proposal.until
  : stage.value?.holdUntil ?? addDays(today.value, 1))
const startedOn = ref('')
const finishedOn = ref('')
const reason = ref((props.proposal?.form === 'hold' ? stage.value?.holdReason : stage.value?.delayReason) ?? '')

const busy = ref(false)
const problem = ref<string | null>(null)
const errors = ref<Record<string, string[]>>({})
const changes = ref<HistoryEntry[] | null>(null)

const nothingAllowed = computed(() => !!stage.value && !Object.values(stage.value.can).some(Boolean))

onMounted(() => dialog.value?.showModal())

/** The pressed button disappears, so the focus moves to what replaced it. The next Tab reaches its first field. */
watch(form, async () => {
  await nextTick()
  dialog.value?.querySelector<HTMLElement>('.form, .buttons')?.focus()
})

/** Somebody finished the stage while the form was open: the form now asks for the real finish, not for the forecast. */
watch(() => stage.value?.status, () => {
  finishedOn.value = stage.value?.finish ?? ''
})

function openForm(name: FormName) {
  form.value = name
  reason.value = (name === 'hold' ? stage.value?.holdReason : name === 'delay' ? stage.value?.delayReason : null) ?? ''
  startedOn.value = stage.value?.start ?? ''
  finishedOn.value = stage.value?.finish ?? ''
  problem.value = null
  errors.value = {}
}

async function run(request: Promise<ApiResult<unknown>>) {
  busy.value = true
  problem.value = null
  errors.value = {}
  changes.value = null
  const result = await request
  busy.value = false

  if (result.ok) return dialog.value?.close()
  if (result.kind === 'conflict') {
    // The person sees the new state now, so the next press is a new decision about it.
    version.value = result.conflict.order.version
    changes.value = result.conflict.changes
    return
  }
  if (result.kind === 'invalid') errors.value = result.errors
  problem.value = result.message
}

function start() {
  if (stage.value && missingOf(stage.value).length > 0) form.value = 'start'
  else startWithout()
}
function startWithout() {
  if (stage.value) void run(actions.start(props.order, stage.value, version.value))
}
function startWithAll() {
  if (stage.value) void run(materials.arriveAndStart(props.order, stage.value, version.value))
}
function finish() {
  if (stage.value) void run(actions.finish(props.order, stage.value, version.value))
}
function saveDelay() {
  if (stage.value) void run(actions.delay(props.order, stage.value, version.value, days.value, reason.value.trim()))
}
function saveHold() {
  if (stage.value) void run(actions.hold(props.order, stage.value, version.value, until.value, reason.value.trim()))
}
function clearHold() {
  if (stage.value) void run(actions.hold(props.order, stage.value, version.value, null, ''))
}
function saveDates() {
  if (!stage.value) return
  // The finish of work in progress is only a forecast, so it is not sent.
  const finish = stage.value.status === 'done' ? finishedOn.value : null
  void run(actions.correctDates(props.order, stage.value, version.value, startedOn.value, finish, reason.value.trim()))
}
function stepBack(why: string) {
  if (stage.value) void run(actions.stepBack(props.order, stage.value, version.value, why))
}
</script>

<template>
  <dialog
    ref="dialog"
    class="dialog"
    :aria-labelledby="`${id}-title`"
    @close="emit('close')"
  >
    <template v-if="stage">
      <header>
        <div>
          <h2 :id="`${id}-title`">
            {{ stage.name }}
          </h2>
          <p class="hint">
            <NuxtLink :to="`/orders/${order.id}`">
              {{ order.number }} {{ order.title }}
            </NuxtLink>, {{ order.customer }}
          </p>
        </div>
        <button
          class="button quiet close"
          type="button"
          aria-label="Close"
          @click="dialog?.close()"
        >
          <AppIcon name="close" />
        </button>
      </header>

      <dl>
        <dt>Team</dt>
        <dd><TeamLabel :team="stage.team" /></dd>
        <dt>State</dt>
        <dd>
          {{ LOOK_LABELS[stageLook(stage)] }}
          <template v-if="stageLook(stage) === 'waiting' && waitsFor.length">
            for {{ waitsFor.filter(item => item.status !== 'done').map(item => item.name).join(', ') }}
          </template>
        </dd>
        <dt>Dates</dt>
        <dd>
          <strong>{{ formatSpan(stage.start, stage.finish) }}</strong>
          <span
            v-if="stage.movedDays !== 0"
            class="moved"
          >{{ movedText(stage.movedDays) }}</span>
          <span
            v-if="waitText(stage, today, holidays)"
            class="moved"
          >{{ waitText(stage, today, holidays) }}</span>
        </dd>
        <template v-if="stage.movedDays !== 0">
          <dt>First plan</dt>
          <dd>{{ formatSpan(stage.baselineStart, stage.baselineFinish) }}</dd>
        </template>
        <dt>Work</dt>
        <dd>
          {{ countDays(stage.durationDays) }}<template v-if="stage.delayDays">
            and {{ countDays(stage.delayDays) }} of delay: {{ stage.delayReason }}
          </template>
        </dd>
        <template v-if="stage.notBefore">
          <dt>Not before</dt>
          <dd>{{ formatDayLong(stage.notBefore) }}</dd>
        </template>
        <template v-if="stage.holdUntil">
          <dt>On hold until</dt>
          <dd>{{ formatDayLong(stage.holdUntil) }}: {{ stage.holdReason }}</dd>
        </template>
        <template v-if="materialsOf(stage).length">
          <dt>Materials</dt>
          <dd>{{ hereText(stage) }}</dd>
        </template>
        <template v-if="followedBy.length">
          <dt>Followed by</dt>
          <dd>{{ followedBy.map(item => item.name).join(', ') }}</dd>
        </template>
      </dl>

      <ConflictNotice
        v-if="changes"
        :changes="changes"
        advice="The facts above are up to date. Check them, then press the button again if it is still right."
      />
      <p
        v-else-if="changedMeanwhile"
        class="message warning"
        role="status"
      >
        This order has just been changed by someone. The facts above are up to date and your text is kept.
      </p>
      <p
        v-if="problem"
        class="message error"
        role="alert"
      >
        {{ problem }}
      </p>

      <StartChoice
        v-if="form === 'start' && stage.can.start"
        class="form"
        tabindex="-1"
        :stage="stage"
        :busy="busy"
        @all="startWithAll"
        @without="startWithout"
        @cancel="form = null"
      />

      <form
        v-else-if="form === 'delay' && stage.can.delay"
        class="form"
        tabindex="-1"
        @submit.prevent="saveDelay"
      >
        <h3>Report a delay</h3>
        <div class="field">
          <label :for="`${id}-days`">Extra working days</label>
          <div class="stepper">
            <button
              class="button"
              type="button"
              aria-label="One day less"
              :disabled="days <= 0"
              @click="days--"
            >
              −
            </button>
            <input
              :id="`${id}-days`"
              v-model.number="days"
              class="input"
              type="number"
              min="0"
              :max="MAX_DELAY_DAYS"
              required
              :aria-describedby="`${id}-sum`"
            >
            <button
              class="button"
              type="button"
              aria-label="One day more"
              :disabled="days >= MAX_DELAY_DAYS"
              @click="days++"
            >
              +
            </button>
          </div>
          <p
            :id="`${id}-sum`"
            class="hint"
          >
            Planned {{ countDays(stage.durationDays) }} + {{ days || 0 }} = {{ stage.durationDays + (days || 0) }} working days.
            <template v-if="stage.delayDays">
              This replaces the earlier delay of {{ countDays(stage.delayDays) }}.
            </template>
          </p>
          <p
            v-if="errors.days"
            class="error-text"
          >
            {{ errors.days.join(' ') }}
          </p>
        </div>
        <div
          v-if="days !== 0"
          class="field"
        >
          <label :for="`${id}-delay-reason`">What happened?</label>
          <textarea
            :id="`${id}-delay-reason`"
            v-model="reason"
            class="input"
            rows="2"
            maxlength="500"
            required
          />
          <p
            v-if="errors.reason"
            class="error-text"
          >
            {{ errors.reason.join(' ') }}
          </p>
        </div>
        <div class="actions">
          <button
            class="button primary"
            :disabled="busy"
          >
            {{ days === 0 ? 'Remove the delay' : 'Save the delay' }}
          </button>
          <button
            class="button quiet"
            type="button"
            @click="form = null"
          >
            Back
          </button>
        </div>
      </form>

      <form
        v-else-if="form === 'hold' && stage.can.hold"
        class="form"
        tabindex="-1"
        @submit.prevent="saveHold"
      >
        <h3>Cannot start yet</h3>
        <div class="field">
          <label :for="`${id}-until`">Not before</label>
          <input
            :id="`${id}-until`"
            v-model="until"
            class="input"
            type="date"
            :min="today"
            required
          >
          <p
            v-if="errors.until"
            class="error-text"
          >
            {{ errors.until.join(' ') }}
          </p>
        </div>
        <div class="field">
          <label :for="`${id}-hold-reason`">What are you waiting for?</label>
          <textarea
            :id="`${id}-hold-reason`"
            v-model="reason"
            class="input"
            rows="2"
            maxlength="500"
            required
          />
          <p
            v-if="errors.reason"
            class="error-text"
          >
            {{ errors.reason.join(' ') }}
          </p>
        </div>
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
            @click="form = null"
          >
            Back
          </button>
        </div>
      </form>

      <form
        v-else-if="form === 'dates' && stage.can.correctDates"
        class="form"
        tabindex="-1"
        @submit.prevent="saveDates"
      >
        <h3>Correct the dates</h3>
        <p class="hint">
          For a button that was pressed late. The stages after this one move to fit the real dates.
        </p>
        <div class="field">
          <label :for="`${id}-started`">Really started on</label>
          <input
            :id="`${id}-started`"
            v-model="startedOn"
            class="input"
            type="date"
            :max="today"
            required
            :aria-invalid="!!errors.startedOn"
            :aria-describedby="errors.startedOn ? `${id}-started-error` : undefined"
          >
          <p
            v-if="errors.startedOn"
            :id="`${id}-started-error`"
            class="error-text"
          >
            {{ errors.startedOn.join(' ') }}
          </p>
        </div>
        <div
          v-if="stage.status === 'done'"
          class="field"
        >
          <label :for="`${id}-finished`">Really finished on</label>
          <input
            :id="`${id}-finished`"
            v-model="finishedOn"
            class="input"
            type="date"
            :max="today"
            required
            :aria-invalid="!!errors.finishedOn"
            :aria-describedby="errors.finishedOn ? `${id}-finished-error` : undefined"
          >
          <p
            v-if="errors.finishedOn"
            :id="`${id}-finished-error`"
            class="error-text"
          >
            {{ errors.finishedOn.join(' ') }}
          </p>
        </div>
        <div class="field">
          <label :for="`${id}-dates-reason`">Why was the date wrong?</label>
          <textarea
            :id="`${id}-dates-reason`"
            v-model="reason"
            class="input"
            rows="2"
            maxlength="500"
            required
          />
          <p
            v-if="errors.reason"
            class="error-text"
          >
            {{ errors.reason.join(' ') }}
          </p>
        </div>
        <div class="actions">
          <button
            class="button primary"
            :disabled="busy"
          >
            Save the dates
          </button>
          <button
            class="button quiet"
            type="button"
            @click="form = null"
          >
            Back
          </button>
        </div>
      </form>

      <ReasonForm
        v-else-if="form === 'step_back' && stage.can.stepBack"
        class="form"
        tabindex="-1"
        :explanation="stage.status === 'done'
          ? 'The stage goes back to “in progress” and its finish date is cleared.'
          : 'The stage goes back to “to do”. Its start date and its delay are cleared.'"
        submit-label="Move one step back"
        :busy="busy"
        @submit="stepBack"
        @cancel="form = null"
      />

      <div
        v-else
        class="actions buttons"
        tabindex="-1"
      >
        <button
          v-if="stage.can.start"
          class="button primary"
          type="button"
          :disabled="busy"
          @click="start"
        >
          Start
        </button>
        <button
          v-if="stage.can.finish"
          class="button primary"
          type="button"
          :disabled="busy"
          @click="finish"
        >
          Finish
        </button>
        <button
          v-if="stage.can.delay"
          class="button"
          type="button"
          @click="openForm('delay')"
        >
          {{ stage.delayDays ? 'Change the delay' : 'Report a delay' }}
        </button>
        <button
          v-if="stage.can.hold"
          class="button"
          type="button"
          @click="openForm('hold')"
        >
          {{ stage.holdUntil ? 'Change the hold' : 'Cannot start yet' }}
        </button>
        <button
          v-if="stage.can.hold && stage.holdUntil"
          class="button"
          type="button"
          :disabled="busy"
          @click="clearHold"
        >
          Remove the hold
        </button>
        <button
          v-if="stage.can.correctDates"
          class="button"
          type="button"
          @click="openForm('dates')"
        >
          Correct the dates
        </button>
        <button
          v-if="stage.can.stepBack"
          class="button quiet"
          type="button"
          @click="openForm('step_back')"
        >
          Move one step back
        </button>
        <p
          v-if="nothingAllowed"
          class="hint"
        >
          There is nothing you can change in this stage now.
        </p>
      </div>
    </template>
    <p v-else>
      This stage was removed from the plan.
      <button
        class="button"
        type="button"
        @click="dialog?.close()"
      >
        Close
      </button>
    </p>
  </dialog>
</template>

<style scoped>
.dialog {
  width: min(500px, calc(100vw - 20px));
  max-height: calc(100dvh - 20px);
  padding: 20px;
  border: 1px solid var(--line-strong);
  border-radius: 8px;
  background: var(--surface);
  color: var(--ink);
}

.dialog[open] {
  display: grid;
  gap: 16px;
}

.dialog::backdrop {
  background: rgb(20 18 14 / 45%);
}

header {
  display: flex;
  align-items: start;
  justify-content: space-between;
  gap: 12px;
}

h2 {
  font-size: 19px;
}

.close {
  width: 36px;
  padding: 0;
  margin: -6px -8px 0 0;
}

dl {
  display: grid;
  gap: 5px 16px;
  grid-template-columns: max-content 1fr;
}

dt {
  color: var(--ink-soft);
}

.moved {
  display: block;
  color: var(--ink-soft);
}

.form {
  display: grid;
  gap: 14px;
  padding-top: 16px;
  border-top: 1px solid var(--line);
}

.buttons {
  padding-top: 16px;
  border-top: 1px solid var(--line);
}

.form:focus,
.buttons:focus {
  outline: none;
}

.stepper {
  display: flex;
  gap: 6px;
}

.stepper .input {
  width: 84px;
  text-align: center;
}
</style>
