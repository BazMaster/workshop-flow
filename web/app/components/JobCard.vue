<script setup lang="ts">
import type { HistoryEntry, Order, Stage } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'
import { formatDay, formatDayLong } from '~/utils/calendar'
import { downloadUrl } from '~/utils/files'
import { movedText } from '~/utils/labels'
import { missingOf } from '~/utils/materials'
import { newestFiles } from '~/utils/orders'

/** One stage on the team screen, with large buttons for people who stand at a machine. */
const props = defineProps<{ order: Order, stage: Stage }>()
const emit = defineEmits<{ report: [form: 'delay' | 'hold'] }>()

const actions = useStageActions()
const materials = useMaterials()
const busy = ref(false)
/** True while the person decides what to do about materials that are not marked as arrived. */
const choosing = ref(false)
const problem = ref<string | null>(null)
const changes = ref<HistoryEntry[] | null>(null)

const files = computed(() => newestFiles(props.order.files, 3))
const waitsFor = computed(() => props.order.stages
  .filter(stage => props.stage.dependsOn.includes(stage.id) && stage.status !== 'done')
  .map(stage => stage.name))

function start() {
  if (missingOf(props.stage).length > 0) choosing.value = true
  else void run(actions.start(props.order, props.stage, props.order.version))
}

async function run(request: Promise<ApiResult<unknown>>) {
  busy.value = true
  problem.value = null
  changes.value = null
  const result = await request
  busy.value = false
  choosing.value = false
  if (result.ok) return
  if (result.kind === 'conflict') changes.value = result.conflict.changes
  else problem.value = result.message
}
</script>

<template>
  <article
    class="job"
    :class="`team-${stage.team}`"
  >
    <div class="what">
      <h3>{{ stage.name }}</h3>
      <NuxtLink :to="`/orders/${order.id}`">
        {{ order.number }} {{ order.title }}
      </NuxtLink>
      <p class="hint">
        {{ order.customer }}
      </p>
    </div>
    <div class="when">
      <p v-if="stage.status === 'todo' && stage.start">
        Start {{ formatDayLong(stage.start) }}
      </p>
      <p v-if="stage.finish">
        <strong>Finish {{ formatDayLong(stage.finish) }}</strong>
      </p>
      <p v-if="movedText(stage.movedDays)">
        {{ movedText(stage.movedDays) }}
      </p>
      <p class="order-due">
        Order due {{ formatDay(order.dueDate) }} <LateBadge :order="order" />
      </p>
    </div>
    <p v-if="stage.delayReason">
      Delay: {{ stage.delayReason }}
    </p>
    <p v-if="stage.holdUntil">
      On hold until {{ formatDayLong(stage.holdUntil) }}: {{ stage.holdReason }}
    </p>
    <p v-if="waitsFor.length > 0">
      Waits for {{ waitsFor.join(', ') }}
    </p>

    <StageMaterials
      :order="order"
      :stage="stage"
      large
    />

    <ul
      v-if="files.length > 0"
      class="files"
    >
      <li
        v-for="file in files"
        :key="file.id"
      >
        <a
          :href="downloadUrl(file.versions[0]?.id ?? 0)"
          download
        ><AppIcon name="file" />{{ file.name }}, version {{ file.versions[0]?.number }}</a>
      </li>
    </ul>

    <ConflictNotice
      v-if="changes"
      :changes="changes"
      advice="You see the newest state now. If your action is still right, tap again."
    />
    <p
      v-if="problem"
      class="message error"
      role="alert"
    >
      {{ problem }}
    </p>

    <StartChoice
      v-if="choosing && stage.can.start"
      :stage="stage"
      :busy="busy"
      @all="run(materials.arriveAndStart(order, stage, order.version))"
      @without="run(actions.start(order, stage, order.version))"
      @cancel="choosing = false"
    />
    <div
      v-else-if="stage.can.start || stage.can.finish || stage.can.delay || stage.can.hold"
      class="buttons"
    >
      <button
        v-if="stage.can.start"
        class="button large primary"
        type="button"
        :disabled="busy"
        @click="start"
      >
        Start<span class="visually-hidden"> {{ stage.name }}, {{ order.number }}</span>
      </button>
      <button
        v-if="stage.can.finish"
        class="button large primary"
        type="button"
        :disabled="busy"
        @click="run(actions.finish(order, stage, order.version))"
      >
        Finish<span class="visually-hidden"> {{ stage.name }}, {{ order.number }}</span>
      </button>
      <button
        v-if="stage.can.delay"
        class="button large"
        type="button"
        @click="emit('report', 'delay')"
      >
        Report a delay
      </button>
      <button
        v-if="stage.can.hold"
        class="button large"
        type="button"
        @click="emit('report', 'hold')"
      >
        Cannot start yet
      </button>
    </div>
  </article>
</template>

<style scoped>
.job {
  display: grid;
  align-content: start;
  padding: 14px 16px;
  border: 1px solid var(--line-strong);
  border-left: 6px solid var(--team);
  border-radius: var(--radius);
  background: var(--surface);
  gap: 10px;
}

h3 {
  font-size: 20px;
  line-height: 1.2;
}

.what,
.when {
  display: grid;
  gap: 2px;
  justify-items: start;
}

.order-due {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
}

.files a {
  display: inline-flex;
  min-height: 44px;
  align-items: center;
  gap: 6px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.buttons .button {
  min-width: 130px;
  flex: 1;
}
</style>
