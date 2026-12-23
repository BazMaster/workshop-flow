import { createApiClient, type ApiClient } from '~/utils/apiClient'

/** The API client connected to the browser: cookies, `$fetch` and the sign-in page. */
export function useApi(): ApiClient {
  const router = useRouter()
  const { forgetPerson } = useSession()

  return createApiClient({
    cookies: () => document.cookie,
    send: (path, options) => $fetch(path, { ...options, retry: false }),
    onSignedOut: () => {
      const next = router.currentRoute.value.fullPath
      forgetPerson()
      if (!next.startsWith('/sign-in')) void router.push({ path: '/sign-in', query: { next } })
    },
  })
}
