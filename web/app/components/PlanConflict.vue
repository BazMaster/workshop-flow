<script setup lang="ts">
import type { HistoryEntry, Plan } from '~/types/api'
import { planDifferences, type Difference } from '~/utils/conflict'

/** The panel after a conflict in the order form. Nothing is replaced until the person says so. */
const props = defineProps<{
  changes: HistoryEntry[]
  mine: Plan
  latest: Plan
  /** True when the person kept the text and now compares it with the latest plan. */
  comparing: boolean
}>()
const emit = defineEmits<{ startOver: [], keepMine: [], takeLatest: [difference: Difference] }>()

const differences = computed(() => planDifferences(props.mine, props.latest))
</script>

<template>
  <section
    class="message warning conflict"
    role="alert"
    aria-labelledby="conflict-title"
  >
    <h2 id="conflict-title">
      This order was changed while you were editing
    </h2>
    <p>Your text is still in the form and has not been saved. This happened in the meantime:</p>
    <HistoryList
      :entries="changes"
      compact
    />

    <div
      v-if="!comparing"
      class="actions"
    >
      <button
        class="button primary"
        type="button"
        @click="emit('keepMine')"
      >
        Keep my text and check it against the latest
      </button>
      <button
        class="button"
        type="button"
        @click="emit('startOver')"
      >
        Load the latest and start over
      </button>
    </div>

    <template v-else>
      <template v-if="differences.length > 0">
        <h3>Your form and the latest plan differ here</h3>
        <p>Saving puts “your form” into the plan. Take the latest value where the other person is right.</p>
        <div class="scroll">
          <table>
            <thead>
              <tr>
                <th scope="col">
                  Where
                </th>
                <th scope="col">
                  Your form
                </th>
                <th scope="col">
                  Latest plan
                </th>
                <th><span class="visually-hidden">Choice</span></th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="difference in differences"
                :key="difference.id"
              >
                <th scope="row">
                  {{ difference.label }}
                </th>
                <td>{{ difference.mine }}</td>
                <td>{{ difference.latest }}</td>
                <td>
                  <button
                    class="button small"
                    type="button"
                    :aria-label="`Use the latest: ${difference.label}`"
                    @click="emit('takeLatest', difference)"
                  >
                    Use the latest
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
      <p v-else>
        <strong>Your form is now the same as the latest plan.</strong>
      </p>
      <div>
        <button
          class="button"
          type="button"
          @click="emit('startOver')"
        >
          Load the latest and start over
        </button>
      </div>
    </template>
  </section>
</template>

<style scoped>
.conflict {
  display: grid;
  gap: 10px;
}

.scroll {
  overflow-x: auto;
}

table {
  width: 100%;
  border-collapse: collapse;
}

th,
td {
  padding: 6px 12px 6px 0;
  border-bottom: 1px solid var(--line-strong);
  text-align: left;
  vertical-align: top;
}
</style>
