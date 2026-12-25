import { homeOf } from '~/utils/labels'

/** This only saves people from pages they cannot use. The server checks every request itself. */
export default defineNuxtRouteMiddleware(async (to) => {
  const { session, user, loadSession } = useSession()
  // When the server cannot be reached, app.vue shows the problem instead of the page.
  if (!session.value && !(await loadSession()).ok) return

  if (!user.value) {
    return to.path === '/sign-in' ? undefined : navigateTo({ path: '/sign-in', query: { next: to.fullPath } })
  }
  if (to.path === '/sign-in') return navigateTo(homeOf(user.value.role))
  if (to.meta.needsMaterials && !session.value?.modules.materials) return navigateTo('/')
  if (to.meta.managersOnly && user.value.role !== 'manager') return navigateTo('/')
})
