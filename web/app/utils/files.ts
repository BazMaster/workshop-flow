import type { Session } from '~/types/api'

export function formatSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

export function downloadUrl(versionId: number): string {
  return `/api/file-versions/${versionId}/download`
}

/** An early answer for the person. The server checks the file again. */
export function fileProblem(file: Pick<File, 'name' | 'size'>, limits: Session['upload']): string | null {
  const allowed = limits.extensions.map(extension => extension.toLowerCase().replace(/^\./, ''))
  const extension = file.name.includes('.') ? file.name.split('.').pop()?.toLowerCase() ?? '' : ''
  if (!allowed.includes(extension)) {
    return `This type of file is not allowed. Allowed: ${allowed.join(', ')}.`
  }
  if (file.size > limits.maxBytes) {
    return `The file is ${formatSize(file.size)}. The limit is ${formatSize(limits.maxBytes)}.`
  }
  if (file.size === 0) return 'The file is empty.'
  return null
}
