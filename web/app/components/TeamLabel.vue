<script setup lang="ts">
import type { Team } from '~/types/api'
import { TEAM_LABELS } from '~/utils/labels'

defineProps<{ team: Team }>()
</script>

<template>
  <span
    class="team"
    :class="`team-${team}`"
  >
    <span class="team-swatch" />
    {{ TEAM_LABELS[team] }}
  </span>
</template>

<style scoped>
.team {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
</style>
