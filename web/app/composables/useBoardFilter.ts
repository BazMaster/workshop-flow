import { filterFromQuery, filterToQuery } from '~/utils/orders'

/** The tab and the filters of the board. They live in the address, so a reload, Back and a shared link keep them. */
export function useBoardFilter() {
  const route = useRoute()
  const router = useRouter()

  const first = filterFromQuery(route.query)
  const state = ref(first.state)
  const lateOnly = ref(first.lateOnly)
  const search = ref(first.search)
  const query = computed(() => filterToQuery({ state: state.value, lateOnly: lateOnly.value, search: search.value }))
  /** What this page wrote last. Its own change must not come back and replace letters typed after it. */
  let written = JSON.stringify(query.value)

  watch(query, (now) => {
    const text = JSON.stringify(now)
    if (text === written) return
    written = text
    // Replaced, not added: Back leaves the board instead of walking through every letter of a search.
    void router.replace({ query: now })
  })

  // The address changed without this page: Back, or the "Board" link.
  watch(() => route.query, (now) => {
    const filter = filterFromQuery(now)
    const text = JSON.stringify(filterToQuery(filter))
    if (text === written) return
    written = text
    state.value = filter.state
    lateOnly.value = filter.lateOnly
    search.value = filter.search
  })

  return { state, lateOnly, search }
}
