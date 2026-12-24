<script setup lang="ts">
import type { OrderState } from '~/types/api'
import { filterOrders, isLate } from '~/utils/orders'
import type { StageProposal } from '~/utils/timeline'

useHead({ title: 'Board · Workshop Flow' })

const STATES: { state: OrderState, label: string }[] = [
  { state: 'active', label: 'Active' },
  { state: 'completed', label: 'Completed' },
  { state: 'cancelled', label: 'Cancelled' },
]

const { user } = useSession()
const { orders, lists, movedStages, loadList } = useOrders()
const { today, holidays } = useWorkshop()
const narrow = useNarrowScreen()

const { state, lateOnly, search, write: writeAddress } = useBoardFilter()

// Loaded again on every visit: the old copy stays on the screen until the answer arrives.
watch(state, now => void loadList(now), { immediate: true })

const status = computed(() => lists.value[state.value])
const inState = computed(() => filterOrders(Object.values(orders.value), { state: state.value, lateOnly: false, search: '' }))
const lateCount = computed(() => inState.value.filter(isLate).length)
const shown = computed(() => filterOrders(inState.value, {
  state: state.value,
  // Only active orders can be late, so the filter is hidden for the rest.
  lateOnly: lateOnly.value && state.value === 'active',
  search: search.value,
}))

const opened = ref<{ orderId: number, stageId: number, proposal: StageProposal | null } | null>(null)
const openedOrder = computed(() => opened.value ? orders.value[opened.value.orderId] : undefined)

function resetFilters() {
  lateOnly.value = false
  search.value = ''
}
</script>

<template>
  <main class="board-page">
    <div class="top">
      <h1>Orders</h1>
      <div
        class="tabs"
        role="group"
        aria-label="Which orders"
      >
        <button
          v-for="tab in STATES"
          :key="tab.state"
          type="button"
          :aria-pressed="state === tab.state"
          @click="state = tab.state"
        >
          {{ tab.label }}
        </button>
      </div>
      <label
        v-if="state === 'active'"
        class="late-only"
      >
        <input
          v-model="lateOnly"
          type="checkbox"
        >
        Late only ({{ lateCount }})
      </label>
      <input
        v-model="search"
        class="input search"
        type="search"
        placeholder="Number, title or customer"
        aria-label="Search orders"
        @change="writeAddress"
      >
      <NuxtLink
        v-if="user?.role === 'manager'"
        class="button primary new-order"
        to="/orders/new"
      >
        <AppIcon name="plus" />New order
      </NuxtLink>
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
        @click="loadList(state)"
      >
        Try again
      </button>
    </p>

    <p
      v-if="!status?.loaded && status?.loading"
      class="empty"
    >
      Loading orders
    </p>
    <template v-else-if="status?.loaded">
      <div
        v-if="inState.length === 0"
        class="empty"
      >
        <h2>There are no {{ state }} orders</h2>
        <p v-if="state === 'active' && user?.role === 'manager'">
          Create the first one to see it on the board.
        </p>
      </div>
      <div
        v-else-if="shown.length === 0"
        class="empty"
      >
        <h2>No order fits the filter</h2>
        <button
          class="button"
          type="button"
          @click="resetFilters"
        >
          Show all {{ state }} orders
        </button>
      </div>
      <OrderCards
        v-else-if="narrow"
        :orders="shown"
      />
      <template v-else>
        <OrderTimeline
          :key="state"
          class="timeline"
          :orders="shown"
          :today="today"
          :holidays="holidays"
          :moved-ids="movedStages"
          show-orders
          @open="(orderId, stageId, proposal) => opened = { orderId, stageId, proposal }"
        />
        <div class="bottom">
          <BoardLegend />
          <KeyboardHelp />
        </div>
      </template>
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
.board-page {
  display: flex;
  min-height: 0;
  flex: 1;
  flex-direction: column;
  gap: 12px;
  padding: 14px 20px;
}

.top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 18px;
}

.tabs {
  display: flex;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  background: var(--surface-raised);
}

.tabs button {
  min-height: 34px;
  padding: 4px 14px;
  border: 0;
  border-radius: 4px;
  background: none;
  cursor: pointer;
}

.tabs button[aria-pressed='true'] {
  background: var(--ink);
  color: var(--on-ink);
  font-weight: 600;
}

.late-only {
  display: inline-flex;
  min-height: 34px;
  align-items: center;
  gap: 7px;
}

.late-only input {
  width: 17px;
  height: 17px;
  accent-color: var(--ink);
}

.search {
  width: 250px;
}

.new-order {
  margin-left: auto;
}

.timeline {
  max-height: calc(100dvh - 164px);
}

.bottom {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.empty {
  display: grid;
  gap: 10px;
  padding: 56px 20px;
  justify-items: center;
  text-align: center;
}

@media (max-width: 760px) {
  .board-page {
    padding: 14px;
  }

  .tabs {
    order: 1;
    width: 100%;
  }

  .tabs button {
    min-height: 44px;
    flex: 1;
    padding: 4px 6px;
  }

  .search {
    order: 2;
    width: 100%;
  }

  .late-only {
    order: 3;
    min-height: 44px;
  }

  .late-only input {
    width: 22px;
    height: 22px;
  }
}
</style>
