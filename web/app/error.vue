<script setup lang="ts">
import type { NuxtError } from '#app'

defineProps<{ error: NuxtError }>()
</script>

<template>
  <main class="page">
    <h1>{{ error.status === 404 ? 'This page does not exist' : 'Something went wrong' }}</h1>
    <p>
      <a href="/">Back to the start</a>
    </p>
  </main>
</template>
