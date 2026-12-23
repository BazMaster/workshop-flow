<script setup lang="ts">
import type { Order } from '~/types/api'
import { formatDay } from '~/utils/calendar'
import { isLate } from '~/utils/orders'
import { assignLanes, datedStages, DAY_WIDTH, dayToX, followersOf, laneCount, LANE_HEIGHT, type Axis, type DatedStage, type StageProposal } from '~/utils/timeline'

const props = defineProps<{
  order: Order
  axis: Axis
  holidays: string[]
  /** The stage under the pointer or with the focus, in any row. */
  pointedId: number | null
  tabbableId: number | null
  movedIds: number[]
}>()

const emit = defineEmits<{
  open: [stage: DatedStage, proposal: StageProposal | null]
  point: [stage: DatedStage, bar: HTMLElement]
  leave: []
}>()

const BAR_MIDDLE = 11

const stages = computed(() => datedStages(props.order.stages))
const lanes = computed(() => assignLanes(stages.value))
const height = computed(() => laneCount(lanes.value) * LANE_HEIGHT)
const laneOf = (stage: DatedStage) => lanes.value.get(stage.id) ?? 0
const startX = (stage: DatedStage) => dayToX(stage.start, props.axis.first)
const endX = (day: string) => dayToX(day, props.axis.first) + DAY_WIDTH

const pointed = computed(() => stages.value.find(stage => stage.id === props.pointedId))
const followers = computed(() => pointed.value ? followersOf(pointed.value.id, props.order.stages) : new Set<number>())

function freeAfter(stage: DatedStage): number {
  const next = stages.value
    .filter(other => laneOf(other) === laneOf(stage) && other.start > stage.finish)
    .map(startX)
  return Math.min(props.axis.width, ...next) - endX(stage.finish)
}

/** Lines from what the pointed stage waits for, and onwards to everything that waits for it. */
const connectors = computed(() => {
  const target = pointed.value
  if (!target) return []
  const chain = new Set([target.id, ...followers.value])
  return stages.value.filter(stage => chain.has(stage.id)).flatMap(stage =>
    stages.value.filter(source => stage.dependsOn.includes(source.id)
      && (stage.id === target.id || chain.has(source.id))).map((source) => {
      const x1 = endX(source.finish) - 1
      const x2 = startX(stage) + 1
      const y1 = laneOf(source) * LANE_HEIGHT + BAR_MIDDLE
      const y2 = laneOf(stage) * LANE_HEIGHT + BAR_MIDDLE
      const turn = Math.max(x1, x2 - 8)
      return { id: `${source.id}-${stage.id}`, path: `M${x1} ${y1}H${turn}V${y2}H${x2}`, x: x2, y: y2 }
    }))
})

/** A thin line from the first planned finish to the current one. */
const ghosts = computed(() => stages.value.filter(stage => stage.movedDays !== 0).map((stage) => {
  const planned = endX(stage.baselineFinish)
  const now = endX(stage.finish)
  return {
    id: stage.id,
    left: Math.min(planned, now),
    width: Math.max(2, Math.abs(now - planned)),
    top: laneOf(stage) * LANE_HEIGHT + 23,
    earlier: now < planned,
  }
}))

const dueX = computed(() => endX(props.order.dueDate))
const lateWidth = computed(() => props.order.forecast && isLate(props.order)
  ? endX(props.order.forecast.finish) - dueX.value
  : 0)
</script>

<template>
  <div
    class="track"
    :style="{ width: `${axis.width}px` }"
  >
    <div
      v-if="lateWidth > 0"
      class="late-zone"
      :style="{ left: `${dueX}px`, width: `${lateWidth}px` }"
    />
    <div
      class="due"
      :class="{ late: lateWidth > 0 }"
      :style="{ left: `${dueX}px` }"
      :title="`Due ${formatDay(order.dueDate)}`"
    />
    <div
      class="lanes"
      :style="{ height: `${height}px` }"
    >
      <div
        v-for="ghost in ghosts"
        :key="`ghost-${ghost.id}`"
        class="ghost"
        :class="{ earlier: ghost.earlier }"
        :style="{ left: `${ghost.left}px`, width: `${ghost.width}px`, top: `${ghost.top}px` }"
      />
      <StageBar
        v-for="stage in stages"
        :key="stage.id"
        :order="order"
        :stage="stage"
        :lane="laneOf(stage)"
        :axis-start="axis.first"
        :holidays="holidays"
        :free-after="freeAfter(stage)"
        :tabbable="stage.id === tabbableId"
        :follower="followers.has(stage.id)"
        :moved="movedIds.includes(stage.id)"
        @open="emit('open', stage, $event)"
        @point="emit('point', stage, $event)"
        @leave="emit('leave')"
      />
      <svg
        v-if="connectors.length > 0"
        class="connectors"
        :width="axis.width"
        :height="height"
        aria-hidden="true"
      >
        <g
          v-for="line in connectors"
          :key="line.id"
        >
          <path :d="line.path" />
          <circle
            :cx="line.x"
            :cy="line.y"
            r="3.5"
          />
        </g>
      </svg>
    </div>
  </div>
</template>

<style scoped>
.track {
  position: relative;
  flex: none;
  padding: 10px 0 6px;
}

.lanes {
  position: relative;
}

.late-zone {
  position: absolute;
  top: 0;
  bottom: 0;
  background: var(--late-wash);
  transition: left 0.5s ease, width 0.5s ease;
}

.due {
  position: absolute;
  top: 0;
  bottom: 0;
  width: 0;
  border-left: 2px solid var(--ink);
}

.due::before {
  position: absolute;
  top: 0;
  left: -1px;
  border: 5px solid transparent;
  border-top-color: var(--ink);
  border-left-color: var(--ink);
  content: '';
}

.due.late {
  border-color: var(--late);
}

.due.late::before {
  border-top-color: var(--late);
  border-left-color: var(--late);
}

.ghost {
  position: absolute;
  z-index: 1;
  height: 5px;
  border-bottom: 2px solid var(--line-strong);
  border-left: 2px solid var(--line-strong);
  transition: left 0.5s ease, width 0.5s ease;
}

.ghost.earlier {
  border-right: 2px solid var(--line-strong);
  border-left: 0;
}

.connectors {
  position: absolute;
  z-index: 3;
  top: 0;
  left: 0;
  overflow: visible;
  pointer-events: none;
}

.connectors path {
  fill: none;
  stroke: var(--ink);
  stroke-width: 2;
}

.connectors circle {
  fill: var(--ink);
  stroke: var(--surface);
  stroke-width: 1.5;
}
</style>
