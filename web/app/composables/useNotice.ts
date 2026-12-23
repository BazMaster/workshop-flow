export interface Notice {
  id: number
  text: string
}

const SHOW_MS = 9000

/** One short message about a finished action, also read by screen readers. */
export function useNotice() {
  const notice = useState<Notice | null>('notice', () => null)

  function showNotice(text: string) {
    const id = (notice.value?.id ?? 0) + 1
    notice.value = { id, text }
    setTimeout(() => {
      if (notice.value?.id === id) notice.value = null
    }, SHOW_MS)
  }

  function hideNotice() {
    notice.value = null
  }

  return { notice, showNotice, hideNotice }
}
