export interface RefresherParts {
  heldVersion: (id: number) => number | undefined
  load: (id: number) => Promise<unknown>
}

/**
 * Turns live messages into requests. Several messages about one order become one request, and a
 * message that arrives while the order is loading causes one more request when it is still needed.
 */
export function createRefresher({ heldVersion, load }: RefresherParts) {
  const wanted = new Map<number, number>()
  const loading = new Set<number>()

  async function refresh(id: number): Promise<void> {
    if (loading.has(id)) return
    loading.add(id)
    try {
      while (isNewer(id)) {
        const target = wanted.get(id)
        await load(id)
        // The same version was asked for and did not arrive: stop instead of asking forever.
        if (wanted.get(id) === target) break
      }
    }
    finally {
      loading.delete(id)
      wanted.delete(id)
    }
  }

  function isNewer(id: number): boolean {
    return (wanted.get(id) ?? 0) > (heldVersion(id) ?? 0)
  }

  return function orderChanged(message: { id: number, version: number }): Promise<void> {
    wanted.set(message.id, Math.max(wanted.get(message.id) ?? 0, message.version))
    return refresh(message.id)
  }
}
