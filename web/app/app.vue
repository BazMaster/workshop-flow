<script setup lang="ts">
const { session, user, loadSession } = useSession()
const { refreshVisible } = useOrders()
const live = useLive()

const CHECK_DAY_MS = 5 * 60 * 1000

watch(() => session.value?.realtime?.key, (key) => {
  if (key) live.start(key)
  else live.stop()
}, { immediate: true })

/** Forecasts depend on today, and only the server knows which day it is in the workshop. */
async function checkDay() {
  if (!user.value) return
  const before = session.value?.workshop.today
  await loadSession()
  if (user.value && session.value?.workshop.today !== before) await refreshVisible()
}

async function onVisible() {
  if (document.visibilityState !== 'visible' || !user.value) return
  await loadSession()
  if (user.value) await refreshVisible()
}

let timer: ReturnType<typeof setInterval> | undefined
onMounted(() => {
  timer = setInterval(checkDay, CHECK_DAY_MS)
  document.addEventListener('visibilitychange', onVisible)
})
onUnmounted(() => {
  clearInterval(timer)
  document.removeEventListener('visibilitychange', onVisible)
})

/** The page did not open because the server gave no session, so load everything again. */
function tryAgain() {
  location.reload()
}
</script>

<template>
  <div class="app">
    <main
      v-if="!session"
      class="page unreachable"
    >
      <h1>Workshop Flow cannot reach its server</h1>
      <p>Check the connection and try again.</p>
      <div>
        <button
          class="button primary"
          type="button"
          @click="tryAgain"
        >
          Try again
        </button>
      </div>
    </main>
    <template v-else>
      <AppHeader v-if="user" />
      <NuxtPage />
    </template>
    <AppNotice />
  </div>
</template>

<style scoped>
.app {
  display: flex;
  min-height: 100dvh;
  flex-direction: column;
}

.unreachable {
  display: grid;
  align-content: center;
  gap: 12px;
}
</style>
