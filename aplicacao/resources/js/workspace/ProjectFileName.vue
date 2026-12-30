<script setup lang="ts">
import { fileIconFor, iconFor } from '../iconography/symbols'
import { entryKey } from './projectFileSelection'
import type { FileEntry } from './projectFilesApi'

defineProps<{ entry: FileEntry; withPath?: boolean }>()
const Folder = iconFor('folder')
</script>

<template>
  <span class="file-name">
    <component :is="entry.type === 'directory' ? Folder : fileIconFor(entry.name)" :size="16" aria-hidden="true" />
    <span>{{ withPath ? entryKey(entry) : entry.name }}</span>
  </span>
</template>

<style scoped>
.file-name { display: flex; align-items: center; gap: var(--space-2); overflow-wrap: anywhere }
</style>
