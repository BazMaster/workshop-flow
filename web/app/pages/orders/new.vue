<script setup lang="ts">
import type { Order } from '~/types/api'

definePageMeta({ managersOnly: true })
useHead({ title: 'New order · Workshop Flow' })

const { showNotice } = useNotice()

async function saved(order: Order) {
  showNotice(`${order.number} created.`)
  await navigateTo(`/orders/${order.id}`)
}
</script>

<template>
  <main class="page">
    <h1>New order</h1>
    <PlanForm
      :order="null"
      class="form"
      @saved="saved"
    />
  </main>
</template>

<style scoped>
.form {
  margin-top: 20px;
}
</style>
