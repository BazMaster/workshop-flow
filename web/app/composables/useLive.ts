import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import type { ChannelAuthorizationData } from 'pusher-js/types/src/core/auth/options'
import type { Person } from '~/types/api'
import { createRefresher } from '~/utils/refresher'

export type LiveState = 'off' | 'connecting' | 'live' | 'reconnecting'

/** One connection for the whole page. It is not reactive state, only a handle. */
let echo: Echo<'reverb'> | null = null

export function useLive() {
  const state = useState<LiveState>('live-state', () => 'off')
  const { orders, loadOrder, refreshVisible } = useOrders()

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
      if (status === 'connected') {
        state.value = 'live'
        // Messages sent while the connection was down are lost, so ask for everything again.
        if (wasLive) void refreshVisible()
        wasLive = true
      }
      else {
        state.value = wasLive || status !== 'connecting' ? 'reconnecting' : 'connecting'
      }
    })

    const orderChanged = createRefresher({ heldVersion: id => orders.value[id]?.version, load: loadOrder })
    echo.private('board').listen('.order.changed', orderChanged)
  }

  function stop() {
    echo?.disconnect()
    echo = null
    state.value = 'off'
  }

  return { state, start, stop }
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
