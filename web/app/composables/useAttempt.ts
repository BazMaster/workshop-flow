import type { HistoryEntry, Order } from '~/types/api'
import type { ApiResult } from '~/utils/apiClient'

/** One request of a small form: a second press while it runs does nothing, and a problem is kept for the screen. */
export function useAttempt() {
  const busy = ref(false)
  const problem = ref<string | null>(null)
  const conflict = shallowRef<{ order: Order, changes: HistoryEntry[] } | null>(null)

  function clear() {
    problem.value = null
    conflict.value = null
  }

  async function attempt(request: () => Promise<ApiResult<unknown>>): Promise<boolean> {
    if (busy.value) return false
    busy.value = true
    clear()
    const result = await request()
    busy.value = false
    if (result.ok) return true
    if (result.kind === 'conflict') conflict.value = result.conflict
    else if (result.kind === 'invalid') problem.value = [...new Set(Object.values(result.errors).flat())].join(' ') || result.message
    else if (result.kind === 'not_found') problem.value = 'Somebody has just removed this. The list is up to date now.'
    else problem.value = result.message
    return false
  }

  return { busy, problem, conflict, attempt, clear }
}
