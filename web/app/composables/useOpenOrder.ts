/** The order of the current page: loaded on opening, kept fresh by live updates. */
export function useOpenOrder() {
  const id = Number(useRoute().params.id)
  const { orders, openOrderId, loadOrder } = useOrders()
  const order = computed(() => orders.value[id])
  const problem = ref<string | null>(null)
  /** False while the page may still show an older copy. */
  const loaded = ref(false)

  async function load() {
    const result = await loadOrder(id)
    loaded.value = result.ok || loaded.value
    problem.value = result.ok ? null : result.kind === 'not_found' ? 'This order does not exist.' : result.message
  }

  openOrderId.value = id
  onMounted(load)
  onUnmounted(() => {
    if (openOrderId.value === id) openOrderId.value = null
  })

  return { id, order, loaded, problem, load }
}
