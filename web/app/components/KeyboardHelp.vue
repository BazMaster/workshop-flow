<template>
  <details class="keyboard">
    <summary>Keyboard</summary>
    <dl>
      <dt><kbd>←</kbd> <kbd>→</kbd></dt><dd>Previous or next stage</dd>
      <dt><kbd>↑</kbd> <kbd>↓</kbd></dt><dd>Previous or next order</dd>
      <dt><kbd>Home</kbd> <kbd>End</kbd></dt><dd>First or last stage</dd>
      <dt><kbd>Enter</kbd></dt><dd>Open the stage</dd>
      <dt><kbd>Shift</kbd> <kbd>←</kbd> <kbd>→</kbd></dt><dd>One working day less or more: a delay, or a hold before the start</dd>
      <dt><kbd>Esc</kbd></dt><dd>Close the window or stop dragging</dd>
    </dl>
  </details>
</template>

<style scoped>
.keyboard {
  position: relative;
  flex: none;
}

summary {
  cursor: pointer;
  font-size: 13px;
}

dl {
  position: absolute;
  z-index: 10;
  right: 0;
  bottom: calc(100% + 8px);
  display: grid;
  width: 400px;
  padding: 14px 16px;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  background: var(--surface-raised);
  box-shadow: 0 3px 14px rgb(0 0 0 / 18%);
  gap: 8px 14px;
  grid-template-columns: max-content 1fr;
}

kbd {
  padding: 1px 6px;
  border: 1px solid var(--line-strong);
  border-radius: 3px;
  background: var(--surface);
  font: inherit;
  font-size: 12px;
}
</style>
