<script setup lang="ts">
/** A question that needs a written reason, for example cancelling an order. */
defineProps<{ explanation: string, submitLabel: string, busy: boolean }>()
const emit = defineEmits<{ submit: [reason: string], cancel: [] }>()

const reason = ref('')
const id = useId()
</script>

<template>
  <form
    class="reason"
    @submit.prevent="emit('submit', reason.trim())"
  >
    <p>{{ explanation }}</p>
    <div class="field">
      <label :for="id">Reason</label>
      <textarea
        :id="id"
        v-model="reason"
        class="input"
        rows="2"
        maxlength="500"
        required
      />
    </div>
    <div class="actions">
      <button
        class="button primary"
        :disabled="busy || !reason.trim()"
      >
        {{ submitLabel }}
      </button>
      <button
        class="button quiet"
        type="button"
        @click="emit('cancel')"
      >
        Back
      </button>
    </div>
  </form>
</template>

<style scoped>
.reason {
  display: grid;
  gap: 12px;
}
</style>
