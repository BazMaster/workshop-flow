<script setup lang="ts">
const { state } = useLive()

const TEXT = {
  off: '',
  connecting: 'Connecting',
  live: 'Live',
  reconnecting: 'Reconnecting, data may be old',
}
</script>

<template>
  <span
    class="live"
    :class="state"
    role="status"
  >
    <template v-if="state !== 'off'">
      <span class="dot" />
      {{ TEXT[state] }}
    </template>
  </span>
</template>

<style scoped>
.live {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--ink-soft);
  font-size: 13px;
}

.dot {
  width: 8px;
  height: 8px;
  border: 2px solid currentColor;
  border-radius: 50%;
}

.live.live .dot {
  background: currentColor;
}

.reconnecting {
  color: var(--warn);
  font-weight: 600;
}
</style>
