import type { ApiResult } from '~/utils/apiClient'
import type { Role, Session } from '~/types/api'

/** Who is signed in, and the facts about the workshop: today, holidays, upload limits. */
export function useSession() {
  const session = useState<Session | null>('session', () => null)
  const user = computed(() => session.value?.user ?? null)

  /** Takes the session from an answer and passes the answer on, so a screen can show a problem. */
  function keep(result: ApiResult<Session>): ApiResult<Session> {
    if (result.ok) session.value = result.data
    return result
  }

  async function loadSession() {
    return keep(await useApi().get<Session>('/api/session'))
  }

  async function signIn(email: string, password: string) {
    return keep(await useApi().post<Session>('/api/session', { email, password }))
  }

  async function signInAs(role: Role) {
    return keep(await useApi().post<Session>('/api/demo-session', { role }))
  }

  async function signOut() {
    const result = await useApi().delete('/api/session')
    if (result.ok) forgetPerson()
    return result
  }

  /** Another person may sign in next, so nothing of this one stays in memory. */
  function forgetPerson() {
    if (session.value) session.value = { ...session.value, user: null, realtime: null }
    useOrders().forgetOrders()
  }

  return { session, user, loadSession, signIn, signInAs, signOut, forgetPerson }
}

/** The session on pages that are only open to a signed-in person. */
export function useWorkshop() {
  const { session } = useSession()
  return {
    timeZone: computed(() => session.value?.workshop.timeZone ?? 'UTC'),
    today: computed(() => session.value?.workshop.today ?? ''),
    holidays: computed(() => session.value?.workshop.holidays ?? []),
  }
}
