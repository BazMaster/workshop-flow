<script setup lang="ts">
import type { Role, Team } from '~/types/api'
import { TEAM_LABELS, TEAMS } from '~/utils/labels'
import { teamWork } from '~/utils/orders'
import { addWorkingDays } from '~/utils/calendar'
import type { StageProposal } from '~/utils/timeline'

useHead({ title: 'Team work · Workshop Flow' })

const TEAM_OF_ROLE: Record<Role, Team> = { manager: 'shop', designer: 'design', worker: 'shop' }
const NEXT_LIMIT = 6

const { user } = useSession()
const { orders, lists, loadList } = useOrders()
const { today, holidays } = useWorkshop()
onMounted(() => loadList('active'))

const team = ref<Team>(TEAM_OF_ROLE[user.value?.role ?? 'worker'])
const showAllNext = ref(false)
const status = computed(() => lists.value.active)
const work = computed(() => teamWork(Object.values(orders.value), team.value))
const sections = computed(() => [
  { title: 'In progress', jobs: work.value.inProgress, empty: 'Nobody has started a stage.' },
  { title: 'Ready', jobs: work.value.ready, empty: 'Nothing can start right now.' },
  {
    title: 'Coming next',
    jobs: showAllNext.value ? work.value.next : work.value.next.slice(0, NEXT_LIMIT),
    empty: 'Nothing else is planned.',
  },
])

const opened = ref<{ orderId: number, stageId: number, proposal: StageProposal } | null>(null)
const openedOrder = computed(() => opened.value ? orders.value[opened.value.orderId] : undefined)

/** Opens the form with one day more than now, which the person can change. */
function report(orderId: number, stageId: number, form: 'delay' | 'hold') {
  const stage = orders.value[orderId]?.stages.find(item => item.id === stageId)
  if (!stage) return
  opened.value = {
    orderId,
    stageId,
    proposal: form === 'delay'
      ? { form, days: Math.max(1, stage.delayDays) }
      : { form, until: stage.holdUntil ?? addWorkingDays(stage.start ?? today.value, 1, holidays.value) },
  }
}
</script>

<template>
  <main class="page">
    <div class="top">
      <h1>{{ TEAM_LABELS[team] }} work</h1>
      <div
        v-if="user?.role === 'manager'"
        class="teams"
        role="group"
        aria-label="Team"
      >
        <button
          v-for="item in TEAMS"
          :key="item"
          class="button"
          type="button"
          :aria-pressed="team === item"
          @click="team = item"
        >
          <TeamLabel :team="item" />
        </button>
      </div>
    </div>

    <p
      v-if="status?.error"
      class="message error"
      role="alert"
    >
      {{ status.error }}
      <button
        class="button small"
        type="button"
        @click="loadList('active')"
      >
        Try again
      </button>
    </p>
    <p v-if="!status?.loaded && !status?.error">
      Loading the work
    </p>

    <template v-if="status?.loaded">
      <section
        v-for="section in sections"
        :key="section.title"
        :aria-label="section.title"
      >
        <h2>{{ section.title }}</h2>
        <p
          v-if="section.jobs.length === 0"
          class="hint"
        >
          {{ section.empty }}
        </p>
        <div class="jobs">
          <JobCard
            v-for="{ order, stage } in section.jobs"
            :key="stage.id"
            :order="order"
            :stage="stage"
            @report="report(order.id, stage.id, $event)"
          />
        </div>
      </section>
      <button
        v-if="work.next.length > NEXT_LIMIT && !showAllNext"
        class="button large"
        type="button"
        @click="showAllNext = true"
      >
        Show all {{ work.next.length }}
      </button>
    </template>

    <StageDialog
      v-if="opened && openedOrder"
      :order="openedOrder"
      :stage-id="opened.stageId"
      :proposal="opened.proposal"
      @close="opened = null"
    />
  </main>
</template>

<style scoped>
.page {
  display: grid;
  align-content: start;
  gap: 24px;
  grid-template-columns: minmax(0, 1fr);
}

.top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.teams {
  display: flex;
  gap: 6px;
}

.teams [aria-pressed='true'] {
  border-color: var(--ink);
  box-shadow: inset 0 0 0 1px var(--ink);
}

section {
  display: grid;
  gap: 10px;
}

h2 {
  font-size: 18px;
}

.jobs {
  display: grid;
  align-items: start;
  gap: 12px;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 330px), 1fr));
}
</style>
