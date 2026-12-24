<script setup lang="ts">
import type { PlanStage } from '~/types/api'
import { countDays, TEAM_LABELS, TEAMS } from '~/utils/labels'
import type { StageLock } from '~/utils/plan'

const props = defineProps<{
  position: number
  isFirst: boolean
  isLast: boolean
  others: PlanStage[]
  lock: StageLock
  errors: Record<string, string>
  /** Why the stage cannot be removed, or null. */
  removalProblem: string | null
}>()
const stage = defineModel<PlanStage>({ required: true })
const emit = defineEmits<{ move: [step: -1 | 1], remove: [] }>()

const id = useId()
const label = computed(() => stage.value.name || `Stage ${props.position}`)
const chosen = computed(() => props.others.filter(other => stage.value.dependsOn.includes(other.key)))

function change(values: Partial<PlanStage>) {
  stage.value = { ...stage.value, ...values }
}

function toggle(key: string, on: boolean) {
  const rest = stage.value.dependsOn.filter(item => item !== key)
  change({ dependsOn: on ? [...rest, key] : rest })
}

const textOf = (event: Event) => (event.target as HTMLInputElement).value
/** Escape closes the list, as people expect from a list that opens over the form. */
function closeList(event: KeyboardEvent) {
  const list = event.currentTarget as HTMLDetailsElement
  list.open = false
  list.querySelector('summary')?.focus()
}
</script>

<template>
  <fieldset :class="`team-${stage.team}`">
    <legend class="visually-hidden">
      Stage {{ position }}: {{ label }}
    </legend>

    <div class="field name">
      <label :for="`${id}-name`">Stage {{ position }}</label>
      <input
        :id="`${id}-name`"
        class="input"
        :value="stage.name"
        :disabled="lock !== 'none'"
        :aria-invalid="!!errors.name"
        maxlength="120"
        required
        @input="change({ name: textOf($event) })"
      >
    </div>

    <div class="field">
      <label :for="`${id}-team`">Team</label>
      <select
        :id="`${id}-team`"
        class="input"
        :value="stage.team"
        :disabled="lock !== 'none'"
        :aria-invalid="!!errors.team"
        @change="change({ team: textOf($event) as PlanStage['team'] })"
      >
        <option
          v-for="team in TEAMS"
          :key="team"
          :value="team"
        >
          {{ TEAM_LABELS[team] }}
        </option>
      </select>
    </div>

    <div class="field">
      <label :for="`${id}-days`">Days</label>
      <input
        :id="`${id}-days`"
        class="input"
        type="number"
        min="1"
        max="365"
        :value="stage.durationDays"
        :disabled="lock === 'all'"
        :aria-invalid="!!errors.durationDays"
        required
        @input="change({ durationDays: Number(textOf($event)) })"
      >
    </div>

    <div class="field">
      <label :for="`${id}-before`">Not before</label>
      <input
        :id="`${id}-before`"
        class="input"
        type="date"
        :value="stage.notBefore ?? ''"
        :disabled="lock !== 'none'"
        :aria-invalid="!!errors.notBefore"
        @input="change({ notBefore: textOf($event) || null })"
      >
    </div>

    <div class="field">
      <span class="label">Depends on</span>
      <p
        v-if="lock !== 'none'"
        class="locked-value"
      >
        {{ chosen.map(other => other.name).join(', ') || 'Nothing' }}
      </p>
      <details
        v-else
        class="depends"
        @keydown.esc="closeList"
      >
        <summary
          class="input"
          :aria-label="`${label} depends on: ${chosen.map(other => other.name).join(', ') || 'nothing'}`"
        >
          {{ chosen.map(other => other.name || 'unnamed').join(', ') || 'Nothing' }}
        </summary>
        <div class="choices">
          <label
            v-for="other in others"
            :key="other.key"
          >
            <input
              type="checkbox"
              :checked="stage.dependsOn.includes(other.key)"
              @change="toggle(other.key, ($event.target as HTMLInputElement).checked)"
            >
            {{ other.name || 'unnamed stage' }}
          </label>
          <p
            v-if="others.length === 0"
            class="hint"
          >
            Add another stage first.
          </p>
        </div>
      </details>
    </div>

    <div class="tools">
      <button
        class="button quiet"
        type="button"
        :aria-label="`Move ${label} up`"
        :disabled="isFirst"
        @click="emit('move', -1)"
      >
        <AppIcon name="up" />
      </button>
      <button
        class="button quiet"
        type="button"
        :aria-label="`Move ${label} down`"
        :disabled="isLast"
        @click="emit('move', 1)"
      >
        <AppIcon name="down" />
      </button>
      <button
        class="button quiet"
        type="button"
        :aria-label="removalProblem ? `Remove ${label}. Not possible: ${removalProblem}` : `Remove ${label}`"
        :title="removalProblem ?? 'Remove'"
        :disabled="removalProblem !== null"
        @click="emit('remove')"
      >
        <AppIcon name="close" />
      </button>
    </div>

    <div
      v-if="lock !== 'none' || Object.keys(errors).length > 0"
      class="notes"
    >
      <p
        v-if="lock !== 'none'"
        class="hint"
      >
        <AppIcon name="lock" />
        {{ lock === 'all'
          ? `Done, so it is locked (${countDays(stage.durationDays)}).`
          : 'In progress, so only the number of days can change.' }}
      </p>
      <p
        v-for="(message, field) in errors"
        :key="field"
        class="error-text"
        role="alert"
      >
        {{ message }}
      </p>
    </div>
  </fieldset>
</template>

<style scoped>
fieldset {
  display: grid;
  min-width: 0;
  align-items: start;
  padding: 12px 0 12px 14px;
  border: 0;
  border-top: 1px solid var(--line);
  border-left: 4px solid var(--team);
  margin: 0;
  gap: 8px 12px;
  grid-template-columns: minmax(150px, 2fr) 104px 76px 150px minmax(140px, 1.6fr) 116px;
}

.field > label,
.field > .label {
  color: var(--ink-soft);
  font-size: 12px;
  font-weight: 550;
}

.locked-value {
  padding: 7px 0;
  color: var(--ink-soft);
}

.depends {
  position: relative;
}

.depends summary {
  overflow: hidden;
  cursor: pointer;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.choices {
  position: absolute;
  z-index: 5;
  top: calc(100% + 2px);
  right: 0;
  left: 0;
  display: grid;
  min-width: 180px;
  padding: 6px;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  background: var(--surface-raised);
  box-shadow: 0 3px 14px rgb(0 0 0 / 18%);
}

.choices label {
  display: flex;
  min-height: 34px;
  align-items: center;
  padding: 2px 6px;
  gap: 8px;
}

.choices input {
  width: 17px;
  height: 17px;
  accent-color: var(--ink);
}

.tools {
  display: flex;
  padding-top: 21px;
}

.tools .button {
  width: 38px;
  padding: 0;
}

.notes {
  grid-column: 1 / -1;
}

.notes .hint {
  display: flex;
  align-items: center;
  gap: 6px;
}

@media (max-width: 960px) {
  fieldset {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .name {
    grid-column: 1 / -1;
  }

  .tools {
    padding-top: 0;
    grid-column: 1 / -1;
  }

  .tools .button {
    width: 48px;
  }

  .choices {
    position: static;
    margin-top: 2px;
    box-shadow: none;
  }
}
</style>
