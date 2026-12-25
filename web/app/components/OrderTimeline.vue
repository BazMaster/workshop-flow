<script setup lang="ts">
import type { Order } from '~/types/api'
import { addWorkingDays, daysBetween, formatDay, formatMonth, formatSpan, weekdayOf } from '~/utils/calendar'
import { LOOK_LABELS, movedText, stageLook, TEAM_LABELS } from '~/utils/labels'
import { waitText } from '~/utils/materials'
import { boardAxis, datedStages, DAY_WIDTH, dayToX, movableDay, proposalFor, stageAfterKey, type BoardKey, type DatedStage, type StageProposal } from '~/utils/timeline'

const props = defineProps<{
  orders: Order[]
  today: string
  holidays: string[]
  movedIds: number[]
  /** False on the page of one order, where the left column would repeat the header. */
  showOrders: boolean
}>()

const emit = defineEmits<{ open: [orderId: number, stageId: number, proposal: StageProposal | null] }>()

const DAY_LETTERS = ['S', 'M', 'T', 'W', 'T', 'F', 'S']
const BOARD_KEYS = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End']

const scroller = useTemplateRef<HTMLElement>('scroller')
const axis = computed(() => boardAxis(props.orders, props.today, props.holidays))
const todayX = computed(() => dayToX(props.today, axis.value.first))
const rows = computed(() => props.orders.map(order => datedStages(order.stages)))
const allStages = computed(() => rows.value.flat())

/* The view starts a few days before today, or at the end of the work when all of it is over. */
onMounted(() => {
  if (!scroller.value) return
  const lastDay = props.orders.flatMap(order => datedStages(order.stages)).map(stage => stage.finish).sort().at(-1)
  const anchor = lastDay && lastDay < props.today ? lastDay : props.today
  const back = anchor === props.today ? 4 : 14
  scroller.value.scrollLeft = dayToX(anchor, axis.value.first) - back * DAY_WIDTH
})

/* When an older order appears, the axis grows to the left. Keep the same days in view. */
watch(() => axis.value.first, async (first, before) => {
  const shift = daysBetween(first, before) * DAY_WIDTH
  await nextTick()
  if (scroller.value) scroller.value.scrollLeft += shift
})

/* One stop for the Tab key. Arrow keys move inside the board. */
const lastFocusedId = ref<number | null>(null)
const tabbableId = computed(() => {
  const stages = allStages.value
  const remembered = stages.find(stage => stage.id === lastFocusedId.value)
  return (remembered ?? stages.find(stage => stage.status === 'in_progress') ?? stages[0])?.id ?? null
})

const pointed = ref<{ stage: DatedStage, box: DOMRect } | null>(null)
const pointedStage = computed(() => allStages.value.find(stage => stage.id === pointed.value?.stage.id))

function point(stage: DatedStage, bar: HTMLElement) {
  if (document.activeElement === bar) lastFocusedId.value = stage.id
  pointed.value = { stage, box: bar.getBoundingClientRect() }
}

function onKey(event: KeyboardEvent) {
  const id = Number((event.target as HTMLElement).dataset.stage)
  const stage = allStages.value.find(item => item.id === id)
  if (!stage || event.altKey || event.ctrlKey || event.metaKey || !BOARD_KEYS.includes(event.key)) return

  if (event.shiftKey) {
    if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return
    event.preventDefault()
    const target = addWorkingDays(movableDay(stage), event.key === 'ArrowRight' ? 1 : -1, props.holidays)
    const proposal = proposalFor(stage, target, props.holidays)
    if (proposal) openStage(stage, proposal)
    return
  }

  event.preventDefault()
  const next = stageAfterKey(rows.value, id, event.key as BoardKey)
  scroller.value?.querySelector<HTMLElement>(`[data-stage="${next}"]`)?.focus()
}

function openStage(stage: DatedStage, proposal: StageProposal | null) {
  const order = props.orders.find(item => item.stages.some(({ id }) => id === stage.id))
  pointed.value = null
  if (order) emit('open', order.id, stage.id, proposal)
}

const tipStyle = computed(() => {
  if (!pointed.value) return {}
  const { left, top, bottom } = pointed.value.box
  const below = bottom + 170 < window.innerHeight
  return {
    left: `${Math.max(12, Math.min(left, window.innerWidth - 300))}px`,
    ...(below ? { top: `${bottom + 12}px` } : { bottom: `${window.innerHeight - top + 12}px` }),
  }
})
</script>

<template>
  <div
    ref="scroller"
    class="board"
    :class="{ 'with-orders': showOrders }"
    role="group"
    aria-label="Timeline of orders. Use the arrow keys to move between stages."
    @keydown="onKey"
    @scroll="pointed = null"
  >
    <div class="canvas">
      <div class="head">
        <div
          v-if="showOrders"
          class="corner"
        >
          <span>Order</span>
          <span>Due</span>
          <span>Forecast</span>
        </div>
        <div
          class="axis"
          :style="{ width: `${axis.width}px` }"
        >
          <div class="months">
            <div
              v-for="month in axis.months"
              :key="month.label"
              :style="{ width: `${month.width}px` }"
            >
              <span v-if="month.width > 70">{{ formatMonth(month.label) }}</span>
            </div>
          </div>
          <div class="days">
            <div
              v-for="day in axis.days"
              :key="day.day"
              :class="{ closed: day.closed, monday: day.monday, today: day.day === today }"
              :style="{ width: `${DAY_WIDTH}px` }"
            >
              <span class="letter">{{ DAY_LETTERS[weekdayOf(day.day)] }}</span>
              <span class="number">{{ Number(day.day.slice(8)) }}</span>
            </div>
          </div>
        </div>
      </div>

      <div class="body">
        <div
          class="backdrop"
          aria-hidden="true"
        >
          <div
            v-for="day in axis.days.filter(({ closed, monday }) => closed || monday)"
            :key="day.day"
            :class="{ closed: day.closed, monday: day.monday }"
            :style="{ left: `${day.x}px`, width: `${DAY_WIDTH}px` }"
          />
          <div
            class="today-column"
            :style="{ left: `${todayX}px`, width: `${DAY_WIDTH}px` }"
          />
        </div>

        <div
          v-for="order in orders"
          :key="order.id"
          class="row"
        >
          <div
            v-if="showOrders"
            class="order"
          >
            <div class="names">
              <NuxtLink
                :to="`/orders/${order.id}`"
                :title="order.title"
              >
                {{ order.title }}
              </NuxtLink>
              <span :title="order.customer">{{ order.number }} · {{ order.customer }}</span>
            </div>
            <span>{{ formatDay(order.dueDate) }}</span>
            <div class="forecast">
              <template v-if="order.forecast">
                <strong>{{ formatDay(order.forecast.finish) }}</strong>
                <LateBadge :order="order" />
              </template>
              <span v-else>Cancelled</span>
            </div>
          </div>
          <TimelineRow
            :order="order"
            :axis="axis"
            :holidays="holidays"
            :pointed-id="pointedStage?.id ?? null"
            :tabbable-id="tabbableId"
            :moved-ids="movedIds"
            @open="openStage"
            @point="point"
            @leave="pointed = null"
          />
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div
        v-if="pointed && pointedStage"
        class="tip"
        :style="tipStyle"
        aria-hidden="true"
      >
        <strong>{{ pointedStage.name }}</strong>
        <span>{{ formatSpan(pointedStage.start, pointedStage.finish) }}</span>
        <span>{{ TEAM_LABELS[pointedStage.team] }}, {{ LOOK_LABELS[stageLook(pointedStage)].toLowerCase() }}</span>
        <span v-if="movedText(pointedStage.movedDays)">{{ movedText(pointedStage.movedDays) }}</span>
        <span v-if="pointedStage.delayReason">Delay: {{ pointedStage.delayReason }}</span>
        <span v-if="pointedStage.holdReason">On hold: {{ pointedStage.holdReason }}</span>
        <span v-if="waitText(pointedStage, today, holidays)">{{ waitText(pointedStage, today, holidays) }}</span>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.board {
  --left: 0px;

  position: relative;
  overflow: auto;
  border: 1px solid var(--line);
  background: var(--surface);
  scroll-padding: 60px 40px 20px calc(var(--left) + 20px);
}

.with-orders {
  --left: 376px;
}

.canvas {
  width: max-content;
  min-width: 100%;
}

.head {
  position: sticky;
  z-index: 8;
  top: 0;
  display: flex;
  border-bottom: 1px solid var(--line-strong);
  background: var(--surface);
}

.corner,
.order {
  position: sticky;
  z-index: 7;
  left: 0;
  display: grid;
  width: var(--left);
  flex: none;
  align-items: center;
  padding: 0 12px 0 16px;
  border-right: 1px solid var(--line-strong);
  background: var(--surface);
  gap: 12px;
  grid-template-columns: 1fr 48px 92px;
}

.corner {
  align-items: end;
  padding-bottom: 5px;
  color: var(--ink-soft);
  font-size: 12px;
}

.axis {
  flex: none;
}

.months {
  display: flex;
  height: 24px;
  font-size: 12px;
  font-weight: 650;
}

.months > div {
  flex: none;
}

.months span {
  position: sticky;
  left: calc(var(--left) + 8px);
  display: inline-block;
  padding: 5px 8px 0;
}

.days {
  display: flex;
}

.days > div {
  display: grid;
  height: 34px;
  flex: none;
  align-content: center;
  border-left: 1px solid transparent;
  font-size: 12px;
  justify-items: center;
  line-height: 1.2;
}

.days .monday {
  border-left-color: var(--line);
}

.days .letter {
  color: var(--ink-soft);
  font-size: 10px;
}

.days .closed {
  background: var(--shade);
  color: var(--ink-soft);
}

.days .today,
.days .today .letter {
  background: var(--ink);
  color: var(--on-ink);
  font-weight: 700;
}

.body {
  position: relative;
}

.backdrop {
  position: absolute;
  top: 0;
  bottom: 0;
  left: var(--left);
}

.backdrop > div {
  position: absolute;
  top: 0;
  bottom: 0;
}

.backdrop .closed {
  background: var(--shade);
}

.backdrop .monday {
  border-left: 1px solid var(--line);
}

.backdrop .today-column {
  border-right: 1.5px dashed var(--ink-soft);
  border-left: 1.5px dashed var(--ink-soft);
}

.row {
  position: relative;
  display: flex;
  min-height: 56px;
  border-bottom: 1px solid var(--line);
}

.row:last-child {
  border-bottom: 0;
}

.names {
  display: grid;
  min-width: 0;
}

.names > * {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.names a {
  font-weight: 650;
  text-decoration: none;
}

.names a:hover {
  text-decoration: underline;
}

.names span {
  color: var(--ink-soft);
  font-size: 12px;
}

.forecast {
  display: grid;
  justify-items: start;
}

.tip {
  position: fixed;
  z-index: 20;
  display: grid;
  max-width: 288px;
  gap: 2px;
  padding: 8px 12px;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  background: var(--surface-raised);
  box-shadow: 0 3px 14px rgb(0 0 0 / 18%);
  font-size: 13px;
  pointer-events: none;
}
</style>
