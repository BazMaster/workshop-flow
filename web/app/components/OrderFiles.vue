<script setup lang="ts">
import type { HistoryEntry, Order, OrderFile } from '~/types/api'
import { formatMoment } from '~/utils/calendar'
import { downloadUrl, fileProblem, formatSize } from '~/utils/files'

const props = defineProps<{ order: Order }>()

const { session } = useSession()
const { accept } = useOrders()
const { showNotice } = useNotice()
const { timeZone } = useWorkshop()

const limits = computed(() => session.value?.upload ?? { maxBytes: 0, extensions: [] })
const acceptTypes = computed(() => limits.value.extensions.map(extension => `.${extension.replace(/^\./, '')}`).join(','))

/** Kept after a conflict or a lost connection, so the person does not have to choose it again. */
const chosen = ref<{ file: File, target: OrderFile | null, version: number } | null>(null)
const busy = ref(false)
const problem = ref<string | null>(null)
const changes = ref<HistoryEntry[] | null>(null)

function choose(event: Event, target: OrderFile | null) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  // Cleared, so choosing the same file again also counts as a change.
  input.value = ''
  if (!file) return
  changes.value = null
  problem.value = fileProblem(file, limits.value)
  chosen.value = problem.value ? null : { file, target, version: props.order.version }
}

async function upload() {
  if (!chosen.value) return
  const { file, target, version } = chosen.value
  const body = new FormData()
  body.append('version', String(version))
  body.append('file', file)

  busy.value = true
  problem.value = null
  changes.value = null
  const path = target ? `/api/files/${target.id}/versions` : `/api/orders/${props.order.id}/files`
  const result = await useApi().post<{ data: Order }>(path, body)
  busy.value = false

  if (result.ok) {
    accept(result.data.data)
    chosen.value = null
    showNotice(target ? `New version of ${target.name} saved.` : `${file.name} saved.`)
  }
  else if (result.kind === 'conflict') {
    accept(result.conflict.order)
    chosen.value.version = result.conflict.order.version
    changes.value = result.conflict.changes
  }
  else {
    problem.value = result.kind === 'invalid'
      ? Object.values(result.errors).flat().join(' ') || result.message
      : result.message
  }
}
</script>

<template>
  <section aria-labelledby="files-title">
    <div class="title">
      <h2 id="files-title">
        Files
      </h2>
      <label
        v-if="order.can.upload"
        class="button small pick"
      >
        <AppIcon name="plus" />Add a file
        <input
          class="visually-hidden"
          type="file"
          :accept="acceptTypes"
          @change="choose($event, null)"
        >
      </label>
    </div>

    <ConflictNotice
      v-if="changes"
      :changes="changes"
      advice="Your file is still chosen. Check the changes, then press “Upload” again."
    />
    <p
      v-if="problem"
      class="message error"
      role="alert"
    >
      {{ problem }}
    </p>
    <div
      v-if="chosen"
      class="message chosen"
    >
      <span>
        <strong>{{ chosen.file.name }}</strong>, {{ formatSize(chosen.file.size) }}
        <template v-if="chosen.target"> as a new version of {{ chosen.target.name }}</template>
      </span>
      <span class="actions">
        <button
          class="button primary small"
          type="button"
          :disabled="busy"
          @click="upload"
        >
          {{ busy ? 'Uploading' : 'Upload' }}
        </button>
        <button
          class="button quiet small"
          type="button"
          :disabled="busy"
          @click="chosen = null"
        >
          Do not upload
        </button>
      </span>
    </div>

    <p
      v-if="order.files.length === 0"
      class="hint"
    >
      No files yet.
    </p>
    <ul>
      <li
        v-for="file in order.files"
        :key="file.id"
      >
        <template v-if="file.versions[0]">
          <div class="file">
            <div>
              <a
                :href="downloadUrl(file.versions[0].id)"
                download
              ><AppIcon name="file" />{{ file.name }}</a>
              <p class="hint">
                Version {{ file.versions[0].number }}, newest · {{ formatSize(file.versions[0].size) }} ·
                {{ file.versions[0].uploadedBy }}, {{ formatMoment(file.versions[0].createdAt, timeZone) }}
              </p>
            </div>
            <label
              v-if="order.can.upload"
              class="button small pick"
            >
              New version<span class="visually-hidden"> of {{ file.name }}</span>
              <input
                class="visually-hidden"
                type="file"
                :accept="acceptTypes"
                @change="choose($event, file)"
              >
            </label>
          </div>
          <details v-if="file.versions.length > 1">
            <summary>Older versions ({{ file.versions.length - 1 }})</summary>
            <ul>
              <li
                v-for="old in file.versions.slice(1)"
                :key="old.id"
              >
                <a
                  :href="downloadUrl(old.id)"
                  download
                >Version {{ old.number }}</a>
                <span class="hint">
                  {{ old.originalName }} · {{ formatSize(old.size) }} · {{ old.uploadedBy }}, {{ formatMoment(old.createdAt, timeZone) }}
                </span>
              </li>
            </ul>
          </details>
        </template>
      </li>
    </ul>
    <p
      v-if="order.can.upload"
      class="hint"
    >
      Up to {{ formatSize(limits.maxBytes) }}: {{ limits.extensions.join(', ') }}
    </p>
  </section>
</template>

<style scoped>
section {
  display: grid;
  align-content: start;
  gap: 10px;
}

.title,
.file,
.chosen {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.file > div {
  min-width: 0;
  flex: 1;
}

.file a {
  display: inline-flex;
  max-width: 100%;
  align-items: center;
  font-weight: 600;
  gap: 6px;
  overflow-wrap: anywhere;
}

section > ul > li {
  padding: 10px 0;
  border-top: 1px solid var(--line);
}

details {
  margin-top: 6px;
}

summary {
  width: fit-content;
  cursor: pointer;
  font-size: 13px;
}

details li {
  padding: 4px 0 4px 16px;
}

.pick:focus-within {
  outline: 3px solid var(--focus);
  outline-offset: 2px;
}
</style>
