<script setup lang="ts">
import { LOOK_LABELS, TEAMS, type StageLook } from '~/utils/labels'

const LOOKS: StageLook[] = ['done', 'in_progress', 'ready', 'waiting']
</script>

<template>
  <ul
    class="legend"
    aria-label="Legend"
  >
    <li
      v-for="team in TEAMS"
      :key="team"
    >
      <TeamLabel :team="team" />
    </li>
    <li class="separator" />
    <li
      v-for="look in LOOKS"
      :key="look"
    >
      <i
        class="sample"
        :class="look"
      ><AppIcon
        v-if="look === 'done'"
        name="check"
      /></i>{{ LOOK_LABELS[look] }}
    </li>
    <li class="separator" />
    <li><i class="due" />Due date</li>
    <li><i class="ghost" />Moved from the first plan</li>
  </ul>
</template>

<style scoped>
.legend {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 16px;
  color: var(--ink-soft);
  font-size: 12px;
}

li {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.separator {
  width: 1px;
  height: 14px;
  background: var(--line-strong);
}

.sample {
  display: grid;
  width: 24px;
  height: 14px;
  border: 1px solid var(--ink-soft);
  border-radius: 3px;
  place-items: center;
}

.sample .icon {
  width: 11px;
  height: 11px;
}

.sample.done {
  border-color: transparent;
  background: color-mix(in oklab, var(--ink-soft) 22%, var(--surface));
}

.sample.in_progress {
  background: var(--ink-soft);
}

.sample.ready {
  border-width: 2.5px;
}

.due {
  width: 0;
  height: 14px;
  border-left: 2px solid var(--ink);
}

.ghost {
  width: 22px;
  height: 5px;
  border-bottom: 2px solid var(--line-strong);
  border-left: 2px solid var(--line-strong);
}
</style>
