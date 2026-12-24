import { filterFromQuery, filterToQuery } from '~/utils/orders'

/** Safari refuses more than 100 changes of the address in a short time, so a search is written after a pause. */
const TYPING_PAUSE_MS = 250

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

  let timer: ReturnType<typeof setTimeout> | undefined
  // The address of another page must not change, and a late write would cancel the way to that page.
  onBeforeRouteLeave(() => clearTimeout(timer))
  onScopeDispose(() => clearTimeout(timer))

  function write() {
    clearTimeout(timer)
    const text = JSON.stringify(query.value)
    if (text === written) return
    written = text
    // Replaced, not added: Back leaves the board instead of walking through every step of a search.
    void router.replace({ query: query.value })
  }
  watch([state, lateOnly], write)
  watch(search, () => {
    clearTimeout(timer)
    timer = setTimeout(write, TYPING_PAUSE_MS)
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

  return { state, lateOnly, search, write }
}
