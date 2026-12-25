<script setup lang="ts">
import { ROLE_LABELS } from '~/utils/labels'

const { user, session, signOut } = useSession()
const { showNotice } = useNotice()

async function leave() {
  const result = await signOut()
  if (result.ok) await navigateTo('/sign-in')
  else showNotice(result.message)
}
</script>

<template>
  <header
    v-if="user"
    class="header"
  >
    <div class="brand">
      <strong>Workshop Flow</strong>
      <span class="company">{{ session?.workshop.name }}</span>
    </div>
    <nav aria-label="Main">
      <NuxtLink to="/">
        Board
      </NuxtLink>
      <NuxtLink to="/shop">
        Team work
      </NuxtLink>
      <NuxtLink
        v-if="session?.modules.materials"
        to="/deliveries"
      >
        Deliveries
      </NuxtLink>
      <NuxtLink to="/closed-days">
        Closed days
      </NuxtLink>
    </nav>
    <LiveStatus class="status" />
    <div class="person">
      <span>{{ user.name }} <span class="role">{{ ROLE_LABELS[user.role] }}</span></span>
      <button
        class="button small"
        type="button"
        @click="leave"
      >
        Sign out
      </button>
    </div>
  </header>
</template>

<style scoped>
.header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 24px;
  padding: 8px 20px;
  border-bottom: 1px solid var(--line);
  background: var(--surface);
}

.brand {
  display: flex;
  align-items: baseline;
  gap: 10px;
}

.brand strong {
  font-size: 16px;
}

.company,
.role {
  color: var(--ink-soft);
  font-size: 13px;
}

nav {
  display: flex;
  gap: 4px;
}

nav a {
  padding: 6px 12px;
  border-radius: var(--radius);
  text-decoration: none;
}

nav a:hover {
  background: var(--shade);
}

nav a.router-link-exact-active {
  background: var(--shade);
  box-shadow: inset 0 -2px 0 var(--ink);
  font-weight: 650;
}

.status {
  margin-left: auto;
}

.person {
  display: flex;
  align-items: center;
  gap: 12px;
}

@media (max-width: 760px) {
  .header {
    padding: 8px 14px;
  }

  .company {
    display: none;
  }

  nav {
    order: 3;
    width: 100%;
  }

  nav a {
    flex: 1;
    padding: 10px;
    text-align: center;
  }

  .person {
    width: 100%;
    order: 2;
    justify-content: space-between;
  }
}
</style>
