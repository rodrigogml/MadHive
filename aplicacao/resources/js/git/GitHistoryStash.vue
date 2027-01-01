<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue'
import { stashLayers, type GitStashContents } from './gitStash'
import type { GitPanelContext } from './gitPanel'
import { useGitRequest } from './useGitRequest'
import GitFileList from './GitFileList.vue'

const props = defineProps<{ repo: GitPanelContext; active: boolean; index: number; hash: string }>()
const contents = shallowRef<GitStashContents>()
const { run, error, loading, cancel } = useGitRequest()
const groups = computed(() => contents.value ? stashLayers(contents.value, props) : [])
watch(() => props.active, active => {
  if (!active) cancel()
  else if (!contents.value) void run(signal => props.repo.query<GitStashContents>('stash-files',
    { hash: props.hash, index: props.index }, signal), result => { contents.value = result })
}, { immediate: true })
</script>

<template>
  <div class="git-note">
    <p v-if="loading" role="status">Lendo stash…</p>
    <p v-else-if="error" role="alert">{{ error }}</p>
    <p v-else-if="!groups.length">Nenhuma diferença nesta entrada.</p>
    <div v-for="group in groups" :key="group.name">
      <strong>{{ group.name }}</strong>
      <p v-if="group.layer.truncated" class="git-warning">Lista parcial de arquivos.</p>
      <GitFileList :repo="repo" :files="group.layer.files" :versions="group.versions" />
    </div>
  </div>
</template>
