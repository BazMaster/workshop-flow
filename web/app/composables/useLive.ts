import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import type { ChannelAuthorizationData } from 'pusher-js/types/src/core/auth/options'
import type { Person } from '~/types/api'
import { createRefresher } from '~/utils/refresher'

export type LiveState = 'off' | 'connecting' | 'live' | 'reconnecting'

const RETRY_MS = 10_000

/** One connection for the whole page. It is not reactive state, only a handle. */
let echo: Echo<'reverb'> | null = null
let retry: ReturnType<typeof setTimeout> | undefined

export function useLive() {
  const state = useState<LiveState>('live-state', () => 'off')
  /** Grows when the closed days may have changed, for the page that shows them. */
  const calendarChanges = useState<number>('calendar-changes', () => 0)
  const { orders, loadOrder, refreshCalendar } = useOrders()

  function start(key: string) {
    stop()
    state.value = 'connecting'
    const secure = location.protocol === 'https:'
    const port = Number(location.port) || (secure ? 443 : 80)
    const api = useApi()

    echo = new Echo({
      broadcaster: 'reverb',
      Pusher,
      key,
      wsHost: location.hostname,
      wsPort: port,
      wssPort: port,
      forceTLS: secure,
      enabledTransports: ['ws', 'wss'],
      // Notice a lost network in seconds. The defaults say "Live" for half a minute longer.
      activityTimeout: 15_000,
      pongTimeout: 5_000,
      // Our own API client signs the channels, so an expired token is refreshed here too.
      channelAuthorization: {
        customHandler: async ({ socketId, channelName }, callback) => {
          const result = await api.post<ChannelAuthorizationData>(
            '/api/broadcasting/auth', { socket_id: socketId, channel_name: channelName })
          if (result.ok) callback(null, result.data)
          else callback(new Error(result.message), null)
        },
      },
    })

    let wasLive = false
    echo.connector.onConnectionChange((status) => {
      // An open connection is not enough: messages come only after the channel is confirmed.
      if (status === 'connected') return
      state.value = wasLive || status !== 'connecting' ? 'reconnecting' : 'connecting'
    })

    const orderChanged = createRefresher({ heldVersion: id => orders.value[id]?.version, load: loadOrder })
    const board = echo.private('board')
    board.listen('.order.changed', orderChanged)
    board.listen('.calendar.changed', () => {
      calendarChanges.value++
      void refreshCalendar()
    })
    board.subscribed(() => {
      state.value = 'live'
      wasLive = true
      // Changes made before this moment sent no message to this page, so ask for everything again.
      calendarChanges.value++
      void refreshCalendar()
    })
    board.error(() => {
      // The library does not try again until the next connection.
      state.value = 'reconnecting'
      clearTimeout(retry)
      retry = setTimeout(() => board.subscribe(), RETRY_MS)
    })
  }

  function stop() {
    clearTimeout(retry)
    echo?.disconnect()
    echo = null
    state.value = 'off'
  }

  return { state, calendarChanges, start, stop }
}

/** Names of other managers who have the plan of this order open right now. */
export function usePlanEditors(orderId: number) {
  const { user } = useSession()
  const { state } = useLive()
  const people = ref<Person[]>([])
  const channel = `orders.${orderId}.plan`
  const others = computed(() => people.value.filter(person => person.id !== user.value?.id).map(person => person.name))

  function join() {
    echo?.join(channel)
      .here((present: Person[]) => { people.value = present })
      .joining((person: Person) => { people.value = [...people.value, person] })
      .leaving((person: Person) => { people.value = people.value.filter(({ id }) => id !== person.id) })
  }

  onMounted(() => {
    if (state.value !== 'off') return join()
    // After a reload this page can be ready before the connection starts.
    const stopWatching = watch(state, (now) => {
      if (now === 'off') return
      stopWatching()
      join()
    }, { flush: 'post' })
  })
  onUnmounted(() => echo?.leave(channel))

  return { others }
}
