<script setup lang="ts">
import { ref, watch } from 'vue'
import { projectInitials, type Project } from './project'

const props = defineProps<{ project?: Project }>()
const failed = ref(false)
watch(() => props.project?.logo, () => { failed.value = false })
</script>

<template>
  <span class="project-avatar" :class="{ empty: !project }" aria-hidden="true">
    <img v-if="project?.logo && !failed" :src="project.logo" alt="" draggable="false" @error="failed = true">
    <template v-else>{{ projectInitials(project?.name ?? '') }}</template>
  </span>
</template>

<style scoped>
.project-avatar {
  display: inline-grid; place-items: center; flex: none;
  width: var(--control-md); height: var(--control-md); overflow: hidden;
  border: 1px solid var(--edge); border-radius: 50%;
  background: var(--primary); color: var(--on-primary);
  font-size: var(--font-size-sm); font-weight: 650; line-height: 1;
}
.empty { background: var(--hover); color: var(--sub); font-size: var(--font-size-md) }
img { width: 100%; height: 100%; object-fit: cover }
</style>
