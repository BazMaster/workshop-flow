<script setup lang="ts">
import type { ApiResult } from '~/utils/apiClient'
import type { Role, Session } from '~/types/api'
import { homeOf } from '~/utils/labels'

useHead({ title: 'Sign in · Workshop Flow' })

const { session, signIn, signInAs } = useSession()
const route = useRoute()

const DEMO_ROLES: { role: Role, does: string }[] = [
  { role: 'manager', does: 'Plans orders, agrees dates with customers, can change every stage.' },
  { role: 'designer', does: 'Draws, prepares production files, updates the design stages.' },
  { role: 'worker', does: 'Starts and finishes shop stages and reports delays from a phone.' },
]

const email = ref('')
const password = ref('')
const busy = ref(false)
const problem = ref<string | null>(null)

async function enter(request: Promise<ApiResult<Session>>) {
  busy.value = true
  problem.value = null
  const result = await request
  busy.value = false
  if (!result.ok) {
    problem.value = result.kind === 'invalid'
      ? Object.values(result.errors).flat().join(' ') || result.message
      : result.kind === 'signed_out' ? 'The email or the password is wrong.' : result.message
    return
  }
  const role = result.data.user?.role
  if (role) await navigateTo(pageAfterSignIn(role))
}

/** The page the person asked for, but only a page of this app. */
function pageAfterSignIn(role: Role): string {
  const next = route.query.next
  const isOwnPage = typeof next === 'string' && /^\/(?![/\\])/.test(next) && next !== '/'
  return isOwnPage ? next : homeOf(role)
}
</script>

<template>
  <main class="sign-in">
    <div class="intro">
      <h1>Workshop Flow</h1>
      <p class="value">
        Every order on one board. When a stage is late, everyone sees the new finish date.
      </p>
      <p class="hint">
        {{ session?.workshop.name }}
      </p>
    </div>

    <p
      v-if="problem"
      class="message error"
      role="alert"
    >
      {{ problem }}
    </p>

    <div
      v-if="session?.demoMode"
      class="demo"
    >
      <button
        v-for="{ role, does } in DEMO_ROLES"
        :key="role"
        type="button"
        :disabled="busy"
        @click="enter(signInAs(role))"
      >
        <strong>Enter as {{ role }}</strong>
        <span>{{ does }}</span>
      </button>
      <p class="hint">
        This is a demo. All people, companies and orders are invented.
      </p>
    </div>

    <component
      :is="session?.demoMode ? 'details' : 'div'"
      class="password"
    >
      <summary v-if="session?.demoMode">
        Sign in with email and password
      </summary>
      <form @submit.prevent="enter(signIn(email, password))">
        <div class="field">
          <label for="email">Email</label>
          <input
            id="email"
            v-model="email"
            class="input"
            type="email"
            autocomplete="username"
            required
          >
        </div>
        <div class="field">
          <label for="password">Password</label>
          <input
            id="password"
            v-model="password"
            class="input"
            type="password"
            autocomplete="current-password"
            required
          >
        </div>
        <button
          class="button primary"
          :disabled="busy"
        >
          Sign in
        </button>
      </form>
    </component>
  </main>
</template>

<style scoped>
.sign-in {
  display: grid;
  width: min(480px, 100%);
  margin: auto;
  padding: 32px 20px;
  gap: 24px;
}

h1 {
  font-size: 34px;
  letter-spacing: -0.025em;
}

.intro {
  display: grid;
  gap: 8px;
}

.value {
  font-size: 18px;
}

.demo {
  display: grid;
  gap: 10px;
}

.demo button {
  display: grid;
  gap: 2px;
  padding: 14px 16px;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  background: var(--surface-raised);
  cursor: pointer;
  text-align: left;
}

.demo button:hover {
  border-color: var(--ink);
  box-shadow: inset 4px 0 0 var(--ink);
}

.demo strong {
  font-size: 17px;
}

.demo span {
  color: var(--ink-soft);
}

summary {
  width: fit-content;
  cursor: pointer;
}

form {
  display: grid;
  padding-top: 14px;
  gap: 14px;
}
</style>
