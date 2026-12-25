<script setup lang="ts">
import type { Order, Stage } from '~/types/api'
import { draftProblem, MAX_LINES, MAX_NAME, MAX_UNIT, parseLine, parseList, toItem, withoutQuantity, type DraftMaterial } from '~/utils/materialList'

/** One line per material. Enter takes the line and gives an empty one; a pasted list becomes many lines. Nothing is saved before "Save". */
const props = defineProps<{ order: Order, stage: Stage }>()
const emit = defineEmits<{ close: [] }>()

const id = useId()
const materials = useMaterials()
const { busy, problem, conflict, attempt, clear } = useAttempt()

const line = ref('')
const drafts = ref<(DraftMaterial & { key: number })[]>([])
const names = ref<string[]>([])
const input = useTemplateRef<HTMLInputElement>('input')
let lastKey = 0

onMounted(async () => {
  input.value?.focus()
  const result = await materials.names()
  // Suggestions are only a help, so a problem with them is not shown.
  if (result.ok) names.value = result.data.data
})

function take(taken: DraftMaterial[]): boolean {
  if (drafts.value.length + taken.length > MAX_LINES) {
    problem.value = `Add at most ${MAX_LINES} materials at once. Save these first.`
    return false
  }
  clear()
  drafts.value.push(...taken.map(draft => ({ ...draft, key: ++lastKey })))
  return true
}

function takeLine() {
  if (line.value.trim() && take([parseLine(line.value)])) line.value = ''
}

/** A one-line field would join the lines of a list into one, so a list is taken here. */
function paste(event: ClipboardEvent) {
  const text = event.clipboardData?.getData('text') ?? ''
  if (!/[\r\n]/.test(text.trim())) return
  event.preventDefault()
  const list = parseList(text)
  if (list.problem) problem.value = list.problem
  else take(list.drafts)
}

async function remove(index: number) {
  drafts.value.splice(index, 1)
  // The pressed button is gone.
  await nextTick()
  input.value?.focus()
}

function keepWhole(index: number) {
  const draft = drafts.value[index]
  if (draft) drafts.value[index] = { ...withoutQuantity(draft), key: draft.key }
}

const unanswered = computed(() => drafts.value.filter(draft => draft.question && !draftProblem(draft)).length)
const wrong = computed(() => drafts.value.filter(draft => draftProblem(draft)).length)

async function save() {
  // What is still in the field counts too, but the person has to see how it was read.
  if (line.value.trim()) {
    takeLine()
  }
  if (drafts.value.length === 0 || wrong.value > 0 || unanswered.value > 0) return
  if (await attempt(() => materials.add(props.order, props.stage, props.order.version, drafts.value.map(toItem)))) emit('close')
}
</script>

<template>
  <form
    class="add"
    :aria-label="`Materials for ${stage.name}`"
    @submit.prevent="save"
  >
    <div class="field">
      <label :for="`${id}-line`">What does {{ stage.name }} need?</label>
      <div class="line">
        <input
          :id="`${id}-line`"
          ref="input"
          v-model="line"
          class="input"
          :list="`${id}-names`"
          :maxlength="2 * MAX_NAME"
          autocomplete="off"
          enterkeyhint="next"
          placeholder="Hinges 24 pcs"
          :aria-describedby="`${id}-help`"
          @keydown.enter.prevent="takeLine"
          @paste="paste"
        >
        <button
          class="button"
          type="button"
          :disabled="!line.trim()"
          @click="takeLine(); input?.focus()"
        >
          Next
        </button>
      </div>
      <datalist :id="`${id}-names`">
        <option
          v-for="name in names"
          :key="name"
          :value="name"
        />
      </datalist>
      <p
        :id="`${id}-help`"
        class="hint"
      >
        Enter starts the next line. You can also paste a whole list.
      </p>
    </div>

    <template v-if="drafts.length > 0">
      <h4>Check before saving</h4>
      <ol class="drafts">
        <li
          v-for="(draft, index) in drafts"
          :key="draft.key"
          :class="{ unclear: draft.question }"
        >
          <input
            v-model="draft.name"
            class="input name"
            :maxlength="MAX_NAME"
            :aria-label="`Name ${index + 1}`"
            :aria-invalid="!!draftProblem(draft)"
            @input="draft.question = null"
          >
          <input
            v-model="draft.quantity"
            class="input"
            inputmode="decimal"
            maxlength="12"
            placeholder="quantity"
            :aria-label="`Quantity of ${draft.name || index + 1}`"
            @input="draft.question = null"
          >
          <input
            v-model="draft.unit"
            class="input"
            :maxlength="MAX_UNIT"
            placeholder="unit"
            :aria-label="`Unit of ${draft.name || index + 1}`"
          >
          <button
            class="button quiet remove"
            type="button"
            :aria-label="`Remove ${draft.name || `line ${index + 1}`}`"
            @click="remove(index)"
          >
            <AppIcon name="close" />
          </button>
          <div
            v-if="draft.question || draftProblem(draft)"
            class="note"
          >
            <p
              v-if="draftProblem(draft)"
              class="error-text"
            >
              {{ draftProblem(draft) }}
            </p>
            <template v-else>
              <p class="question">
                <AppIcon name="question" />{{ draft.question }}
              </p>
              <button
                v-if="draft.quantity"
                class="button small"
                type="button"
                @click="draft.question = null"
              >
                Yes, the quantity
              </button>
              <button
                v-if="draft.quantity"
                class="button small"
                type="button"
                @click="keepWhole(index)"
              >
                No, a part of the name
              </button>
              <button
                v-if="!draft.quantity"
                class="button small"
                type="button"
                @click="draft.question = null"
              >
                Leave it without a quantity
              </button>
            </template>
          </div>
        </li>
      </ol>
    </template>

    <ConflictNotice
      v-if="conflict"
      :changes="conflict.changes"
      advice="Your list is still here. Check it, then save again if it is still right."
    />
    <p
      v-if="problem"
      class="message error"
      role="alert"
    >
      {{ problem }}
    </p>
    <p
      v-if="unanswered > 0"
      class="hint"
      role="status"
    >
      {{ unanswered === 1 ? '1 line needs an answer' : `${unanswered} lines need an answer` }} before saving.
    </p>
    <div class="actions">
      <button
        class="button primary"
        :disabled="busy || wrong > 0 || unanswered > 0 || (drafts.length === 0 && !line.trim())"
      >
        {{ drafts.length > 1 ? `Save ${drafts.length} materials` : 'Save' }}
      </button>
      <button
        class="button quiet"
        type="button"
        @click="emit('close')"
      >
        Back
      </button>
    </div>
  </form>
</template>

<style scoped>
.add {
  display: grid;
  gap: 12px;
  max-width: 640px;
}

.line {
  display: flex;
  gap: 6px;
}

h4 {
  margin: 0;
  font-size: 14px;
}

.drafts {
  display: grid;
  gap: 8px;
}

.drafts li {
  display: grid;
  align-items: center;
  gap: 6px;
  grid-template-columns: minmax(0, 1fr) 90px 90px 38px;
}

.drafts .unclear {
  padding-left: 8px;
  border-left: 3px solid var(--warn);
}

.remove {
  padding: 0;
}

.note {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  grid-column: 1 / -1;
}

.question {
  display: inline-flex;
  align-items: center;
  color: var(--warn);
  font-weight: 550;
  gap: 5px;
}

@media (max-width: 760px) {
  .drafts li {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 44px;
  }

  .drafts .name {
    grid-column: 1 / -1;
  }

  .note .button {
    min-height: 44px;
  }
}
</style>
