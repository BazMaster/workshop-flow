<script setup lang="ts">
const { notice, hideNotice } = useNotice()
</script>

<template>
  <div
    class="holder"
    role="status"
  >
    <div
      v-if="notice"
      :key="notice.id"
      class="notice"
    >
      <span>{{ notice.text }}</span>
      <button
        type="button"
        aria-label="Hide this message"
        @click="hideNotice"
      >
        <AppIcon name="close" />
      </button>
    </div>
  </div>
</template>

<style scoped>
.holder {
  position: fixed;
  z-index: 30;
  bottom: 16px;
  left: 50%;
  width: min(560px, calc(100vw - 24px));
  pointer-events: none;
  transform: translateX(-50%);
}

.notice {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 8px 8px 8px 16px;
  border-radius: var(--radius);
  background: var(--ink);
  box-shadow: 0 4px 18px rgb(0 0 0 / 25%);
  color: var(--on-ink);
  pointer-events: auto;
}

.notice button {
  display: grid;
  width: 36px;
  height: 36px;
  flex: none;
  border: 0;
  background: none;
  cursor: pointer;
  place-items: center;
}
</style>
