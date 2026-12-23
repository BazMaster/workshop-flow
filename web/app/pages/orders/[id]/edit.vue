<script setup lang="ts">
import type { Order } from '~/types/api'

definePageMeta({ managersOnly: true })

const { id, order, loaded, problem } = useOpenOrder()
const { others } = usePlanEditors(id)
const { showNotice } = useNotice()
useHead({ title: () => `Plan of ${order.value?.number ?? 'an order'} · Workshop Flow` })

/* Once the form is open it stays, even if someone cancels the order: the text must not vanish. */
const editable = ref(false)
watch(loaded, () => {
  editable.value = order.value?.can.edit ?? false
})

async function saved(result: Order) {
  showNotice(`The plan of ${result.number} is saved.`)
  await navigateTo(`/orders/${id}`)
}
</script>

<template>
  <main class="page">
    <template v-if="order && loaded">
      <p class="hint">
        <NuxtLink :to="`/orders/${id}`">
          {{ order.number }} {{ order.title }}
        </NuxtLink>
      </p>
      <h1>Change the plan</h1>
      <p
        class="editors"
        role="status"
      >
        <strong v-if="others.length > 0">Also editing: {{ others.join(', ') }}</strong>
      </p>
      <PlanForm
        v-if="editable"
        :order="order"
        @saved="saved"
      />
      <p
        v-else
        class="message"
      >
        This order cannot be changed now.
      </p>
    </template>
    <p
      v-else-if="problem"
      class="message error"
      role="alert"
    >
      {{ problem }}
    </p>
    <p v-else>
      Loading the order
    </p>
  </main>
</template>

<style scoped>
.editors {
  min-height: 21px;
  margin-bottom: 12px;
  color: var(--warn);
}
</style>
