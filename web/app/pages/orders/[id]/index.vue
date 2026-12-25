<script setup lang="ts">
import type { HistoryEntry, Order } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'
import { formatDayLong, formatSpan } from '~/utils/calendar'
import { countDays, LOOK_LABELS, movedText, stageLook } from '~/utils/labels'
import { datedStages, type StageProposal } from '~/utils/timeline'

const { id, order, problem } = useOpenOrder()
const { accept, movedStages } = useOrders()
const { today, holidays } = useWorkshop()
const { showNotice } = useNotice()
const narrow = useNarrowScreen()
useHead({ title: () => `${order.value?.number ?? 'Order'} · Workshop Flow` })

const history = ref<HistoryEntry[] | null>(null)
const historyProblem = ref<string | null>(null)

async function loadHistory() {
  const result = await useApi().get<{ data: HistoryEntry[] }>(`/api/orders/${id}/history`)
  historyProblem.value = result.ok ? null : result.message
  // The newest entry has the highest id. A slow old answer has fewer entries and is dropped.
  if (result.ok && result.data.data.length >= (history.value?.length ?? 0)) history.value = result.data.data
}
watch(() => order.value?.version, (version) => {
  if (version) void loadHistory()
}, { immediate: true })

const opened = ref<{ stageId: number, proposal: StageProposal | null } | null>(null)
const stageName = (stageId: number) => order.value?.stages.find(stage => stage.id === stageId)?.name

const cancelling = ref(false)
/** The version the person saw when the cancel form was opened. */
const cancelVersion = ref(0)
const busy = ref(false)
const actionProblem = ref<string | null>(null)
const changes = ref<HistoryEntry[] | null>(null)

function askToCancel() {
  if (!order.value) return
  cancelVersion.value = order.value.version
  cancelling.value = true
}

async function run(request: Promise<ApiResult<{ data: Order }>>, done: string) {
  busy.value = true
  actionProblem.value = null
  changes.value = null
  const result = await request
  busy.value = false
  if (result.ok) {
    accept(result.data.data)
    cancelling.value = false
    showNotice(done)
  }
  else if (result.kind === 'conflict') {
    accept(result.conflict.order)
    cancelVersion.value = result.conflict.order.version
    changes.value = result.conflict.changes
  }
  else {
    actionProblem.value = result.kind === 'invalid'
      ? Object.values(result.errors).flat().join(' ') || result.message
      : result.message
  }
}

function cancelOrder(reason: string) {
  void run(useApi().post(`/api/orders/${id}/cancel`, { version: cancelVersion.value, reason }), 'The order is cancelled.')
}
function restoreOrder() {
  if (order.value) void run(useApi().post(`/api/orders/${id}/restore`, { version: order.value.version }), 'The order is active again.')
}
</script>

<template>
  <main class="page">
    <template v-if="order">
      <header>
        <div class="names">
          <p class="hint">
            {{ order.number }} · {{ order.customer }}
          </p>
          <h1>{{ order.title }}</h1>
        </div>
        <div class="actions">
          <NuxtLink
            v-if="order.can.edit"
            class="button primary"
            :to="`/orders/${order.id}/edit`"
          >
            Change the plan
          </NuxtLink>
          <button
            v-if="order.can.cancel && !cancelling"
            class="button"
            type="button"
            @click="askToCancel"
          >
            Cancel the order
          </button>
          <button
            v-if="order.can.restore"
            class="button primary"
            type="button"
            :disabled="busy"
            @click="restoreOrder"
          >
            Restore the order
          </button>
        </div>
      </header>

      <ConflictNotice
        v-if="changes"
        :changes="changes"
        advice="The page shows the newest state. Check it, then press the button again if it is still right."
      />
      <p
        v-if="problem || actionProblem"
        class="message error"
        role="alert"
      >
        {{ actionProblem ?? problem }}
      </p>
      <ReasonForm
        v-if="cancelling"
        class="message"
        explanation="A cancelled order leaves the board and becomes read-only. A manager can restore it."
        submit-label="Cancel the order"
        :busy="busy"
        @submit="cancelOrder"
        @cancel="cancelling = false"
      />

      <dl class="facts">
        <div>
          <dt>Due date</dt>
          <dd>{{ formatDayLong(order.dueDate) }}</dd>
        </div>
        <div v-if="order.forecast">
          <dt>{{ order.state === 'completed' ? 'Finished' : 'Forecast' }}</dt>
          <dd>{{ formatDayLong(order.forecast.finish) }}</dd>
          <LateBadge :order="order" />
        </div>
        <div v-else>
          <dt>Cancelled</dt>
          <dd class="text">
            {{ order.cancelReason }}
          </dd>
        </div>
        <div v-if="order.customerContact">
          <dt>Customer contact</dt>
          <dd class="text">
            {{ order.customerContact }}
          </dd>
        </div>
        <div v-if="order.internalNote">
          <dt>Internal note, only for managers</dt>
          <dd class="text">
            {{ order.internalNote }}
          </dd>
        </div>
      </dl>

      <section aria-labelledby="stages-title">
        <h2 id="stages-title">
          Stages
        </h2>
        <OrderTimeline
          v-if="!narrow && datedStages(order.stages).length > 0"
          class="timeline"
          :orders="[order]"
          :today="today"
          :holidays="holidays"
          :moved-ids="movedStages"
          :show-orders="false"
          @open="(_, stageId, proposal) => opened = { stageId, proposal }"
        />
        <ol class="stages">
          <li
            v-for="stage in order.stages"
            :key="stage.id"
            :class="{ 'just-moved': movedStages.includes(stage.id) }"
          >
            <button
              type="button"
              @click="opened = { stageId: stage.id, proposal: null }"
            >
              {{ stage.name }}
            </button>
            <TeamLabel :team="stage.team" />
            <span>{{ LOOK_LABELS[stageLook(stage)] }}</span>
            <span>{{ formatSpan(stage.start, stage.finish) }}</span>
            <span class="hint more">
              {{ [
                stage.dependsOn.length ? `After ${stage.dependsOn.map(stageName).join(', ')}` : '',
                stage.delayDays ? `${countDays(stage.delayDays)} of delay: ${stage.delayReason}` : '',
                stage.holdUntil ? `On hold: ${stage.holdReason}` : '',
                movedText(stage.movedDays) ?? '',
              ].filter(Boolean).join(' · ') }}
            </span>
            <StageMaterials
              :order="order"
              :stage="stage"
            />
          </li>
        </ol>
      </section>

      <div class="columns">
        <OrderFiles :order="order" />
        <section aria-labelledby="history-title">
          <h2 id="history-title">
            History
          </h2>
          <p
            v-if="historyProblem"
            class="error-text"
            role="alert"
          >
            {{ historyProblem }}
          </p>
          <HistoryList
            v-if="history"
            :entries="history"
            compact
          />
          <p
            v-else-if="!historyProblem"
            class="hint"
          >
            Loading the history
          </p>
        </section>
      </div>

      <StageDialog
        v-if="opened"
        :order="order"
        :stage-id="opened.stageId"
        :proposal="opened.proposal"
        @close="opened = null"
      />
    </template>

    <template v-else-if="problem">
      <h1>{{ problem }}</h1>
      <p><NuxtLink to="/">Back to the board</NuxtLink></p>
    </template>
    <p v-else>
      Loading the order
    </p>
  </main>
</template>

<style scoped>
.page {
  display: grid;
  align-content: start;
  gap: 24px;
  grid-template-columns: minmax(0, 1fr);
}

header {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  justify-content: space-between;
  gap: 12px 24px;
}

.names {
  min-width: 0;
  overflow-wrap: anywhere;
}

.facts {
  display: flex;
  flex-wrap: wrap;
  padding: 14px 0;
  border-block: 1px solid var(--line-strong);
  gap: 16px 40px;
}

.facts > div {
  max-width: 320px;
}

.facts dt {
  color: var(--ink-soft);
  font-size: 13px;
}

.facts dd {
  font-size: 19px;
  font-weight: 650;
}

.facts .text {
  font-size: 14px;
  font-weight: 400;
  white-space: pre-line;
}

.timeline {
  margin-top: 10px;
}

.stages {
  margin-top: 12px;
}

.stages li {
  display: grid;
  align-items: baseline;
  padding: 8px 4px;
  border-top: 1px solid var(--line);
  gap: 2px 16px;
  grid-template-columns: minmax(130px, 1.2fr) 80px 90px 190px 2fr;
}

/* One more column in all rows, so that the others stay in line. */
@media (min-width: 961px) {
  .stages:has(.materials) li {
    grid-template-columns: minmax(130px, 1.2fr) 80px 90px 190px 2fr 100px;
  }
}

.stages button {
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
  font-weight: 650;
  text-align: left;
  text-decoration: underline;
  text-decoration-color: var(--line-strong);
  text-underline-offset: 3px;
}

.just-moved {
  animation: just-moved 2.4s ease-out;
}

@keyframes just-moved {
  0%,
  60% {
    background: var(--warn-wash);
  }

  100% {
    background: transparent;
  }
}

.columns {
  display: grid;
  align-items: start;
  gap: 32px 48px;
  grid-template-columns: 1fr 1fr;
}

@media (max-width: 960px) {
  .columns {
    grid-template-columns: minmax(0, 1fr);
  }

  .stages li {
    grid-template-columns: 1fr 1fr;
  }

  .stages button {
    min-height: 36px;
    font-size: 16px;
  }

  .more {
    grid-column: 1 / -1;
  }
}
</style>
