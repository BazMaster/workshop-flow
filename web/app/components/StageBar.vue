<script setup lang="ts">
import type { Order } from '~/types/api'
import { addDays, formatDayLong, formatSpan } from '~/utils/calendar'
import { countDays, LOOK_LABELS, movedText, stageLook, TEAM_LABELS } from '~/utils/labels'
import { waitText } from '~/utils/materials'
import { DAY_WIDTH, LANE_HEIGHT, drawnBox, movableDay, nameFitsInside, proposalFor, type Axis, type DatedStage, type StageProposal } from '~/utils/timeline'

const props = defineProps<{
  order: Order
  stage: DatedStage
  lane: number
  axis: Axis
  holidays: string[]
  tabbable: boolean
  follower: boolean
  moved: boolean
}>()

const emit = defineEmits<{
  open: [proposal: StageProposal | null]
  point: [bar: HTMLElement]
  leave: []
}>()

const { today } = useWorkshop()

const GAP = 1.5
const CLICK_TOLERANCE = 4

const look = computed(() => stageLook(props.stage))
const canDragEdge = computed(() => props.stage.status === 'in_progress' && props.stage.can.delay)
const canDragBar = computed(() => props.stage.status === 'todo' && props.stage.can.hold)

/** Whole calendar days the pointer has moved since it was pressed. */
const dragDays = ref(0)
const proposal = computed(() => dragDays.value === 0
  ? null
  : proposalFor(props.stage, addDays(movableDay(props.stage), dragDays.value), props.holidays))

const box = computed(() => {
  const { x, width } = drawnBox(props.stage.start, props.stage.finish, props.axis)
  const shift = dragDays.value * DAY_WIDTH
  if (canDragEdge.value) return { x, width: Math.max(DAY_WIDTH, width + shift) }
  return { x: x + (proposal.value ? shift : 0), width }
})

const nameFits = computed(() => nameFitsInside(props.stage))

const dragText = computed(() => {
  if (!proposal.value) return null
  return proposal.value.form === 'delay'
    ? `${countDays(proposal.value.days)} of delay`
    : `Not before ${formatDayLong(proposal.value.until)}`
})

const description = computed(() => [
  `${props.order.number} ${props.order.title}`,
  props.stage.name,
  `team ${TEAM_LABELS[props.stage.team]}`,
  LOOK_LABELS[look.value].toLowerCase(),
  formatSpan(props.stage.start, props.stage.finish),
  movedText(props.stage.movedDays),
  waitText(props.stage, today.value, props.holidays)?.toLowerCase(),
].filter(Boolean).join(', '))

let pressedAt: number | null = null
let suppressClick = false

function press(event: PointerEvent) {
  // On a touch screen the same movement scrolls the board. A tap opens the dialog instead.
  if (event.pointerType === 'touch' || event.button !== 0) return
  const onEdge = (event.target as HTMLElement).classList.contains('edge')
  if (!(canDragEdge.value ? onEdge : canDragBar.value)) return
  pressedAt = event.clientX
  suppressClick = false
  ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
}

function drag(event: PointerEvent) {
  if (pressedAt === null) return
  const distance = event.clientX - pressedAt
  if (Math.abs(distance) > CLICK_TOLERANCE) suppressClick = true
  dragDays.value = Math.round(distance / DAY_WIDTH)
}

function drop() {
  if (pressedAt === null) return
  const result = proposal.value
  stopDrag()
  if (result) emit('open', result)
}

function stopDrag() {
  pressedAt = null
  dragDays.value = 0
}

function click() {
  // The browser sends a click after a drag too.
  if (!suppressClick) emit('open', null)
  suppressClick = false
}

function escape(event: KeyboardEvent) {
  if (event.key === 'Escape') stopDrag()
}
watch(dragDays, (now, before) => {
  if (now !== 0 && before === 0) {
    window.addEventListener('keydown', escape)
    // The details would cover the place where the bar is going.
    emit('leave')
  }
  if (now === 0) window.removeEventListener('keydown', escape)
})
onUnmounted(() => window.removeEventListener('keydown', escape))
</script>

<template>
  <button
    type="button"
    class="bar"
    :class="[look, `team-${stage.team}`, { follower, moved, 'dragging': dragDays !== 0, 'can-drag': canDragBar }]"
    :style="{ left: `${box.x + GAP}px`, width: `${box.width - GAP * 2}px`, top: `${lane * LANE_HEIGHT}px` }"
    :tabindex="tabbable ? 0 : -1"
    :aria-label="description"
    :data-stage="stage.id"
    @pointerdown="press"
    @pointermove="drag"
    @pointerup="drop"
    @pointercancel="stopDrag"
    @click="click"
    @pointerenter="emit('point', $event.currentTarget as HTMLElement)"
    @focus="emit('point', $event.currentTarget as HTMLElement)"
    @pointerleave="emit('leave')"
    @blur="emit('leave')"
  >
    <AppIcon
      v-if="look === 'done'"
      name="check"
    />
    <span :class="nameFits ? 'inside' : 'after'">{{ stage.name }}</span>
    <span
      v-if="canDragEdge"
      class="edge"
    />
    <span
      v-if="dragText"
      class="drag-text"
    >{{ dragText }}</span>
  </button>
</template>

<style scoped>
.bar {
  position: absolute;
  z-index: 2;
  display: flex;
  height: 22px;
  align-items: center;
  gap: 3px;
  padding: 0 6px;
  border: 1.5px solid var(--team);
  border-radius: 4px;
  background: var(--surface);
  color: var(--ink);
  cursor: pointer;
  font-size: 12px;
  line-height: 1;
  transition: left 0.5s ease, width 0.5s ease, top 0.3s ease;
  white-space: nowrap;
}

.bar:hover {
  box-shadow: 0 0 0 2px var(--line-strong);
}

.bar:focus-visible {
  z-index: 4;
}

.done {
  border-color: transparent;
  background: color-mix(in oklab, var(--team) 20%, var(--surface));
}

.in_progress {
  background: var(--team);
  color: var(--on-team);
  font-weight: 600;
}

.ready {
  border-width: 2.5px;
  font-weight: 600;
}

.waiting {
  border-color: color-mix(in oklab, var(--team) 60%, var(--surface));
  border-width: 1px;
}

.follower {
  box-shadow: 0 0 0 2px var(--ink);
}

.moved {
  animation: moved 2.4s ease-out;
}

@keyframes moved {
  0%,
  60% {
    box-shadow: 0 0 0 4px color-mix(in oklab, var(--warn) 70%, transparent);
  }

  100% {
    box-shadow: 0 0 0 0 transparent;
  }
}

.can-drag {
  cursor: grab;
}

.dragging {
  z-index: 5;
  box-shadow: 0 2px 10px rgb(0 0 0 / 30%);
  cursor: grabbing;
  transition: none;
}

/* The name stays readable when the start of a long bar is scrolled away. */
.inside {
  position: sticky;
  left: calc(var(--left) + 8px);
}

.after {
  position: absolute;
  left: calc(100% + 6px);
  color: var(--ink);
  font-weight: 450;
  /* Keeps the name readable where it crosses the line of the due date. */
  text-shadow: 0 0 2px var(--surface), 0 0 2px var(--surface), 0 0 3px var(--surface), 0 0 3px var(--surface);
}

/* The target is wider than the visible grip and reaches a little over the end of the bar. */
.edge {
  position: absolute;
  top: -4px;
  right: -8px;
  bottom: -4px;
  width: 18px;
  cursor: ew-resize;
  touch-action: none;
}

.edge::after {
  position: absolute;
  top: 9px;
  right: 11px;
  bottom: 9px;
  width: 2px;
  background: var(--on-team);
  content: '';
}

.drag-text {
  position: absolute;
  bottom: calc(100% + 6px);
  left: 0;
  padding: 5px 8px;
  border-radius: 3px;
  background: var(--ink);
  color: var(--on-ink);
  font-weight: 600;
}
</style>
