/** True on a phone, where the timeline is replaced by cards. */
export function useNarrowScreen() {
  const query = window.matchMedia('(max-width: 760px)')
  const narrow = ref(query.matches)
  const update = () => {
    narrow.value = query.matches
  }
  onMounted(() => query.addEventListener('change', update))
  onUnmounted(() => query.removeEventListener('change', update))
  return narrow
}
