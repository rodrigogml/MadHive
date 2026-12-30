<script setup lang="ts">
import { iconFor } from '../iconography/symbols'
import type { DefinitionTarget } from './types'

defineProps<{ target: DefinitionTarget }>()
defineEmits<{ open: [target: DefinitionTarget] }>()
const DefinitionIcon = iconFor('view-definition')
</script>

<template>
    <button type="button" class="definition-link" aria-haspopup="dialog"
        :aria-label="'Ver cartão de definição · ' + target.title" title="Ver cartão de definição"
        @click="$emit('open', target)">
        <DefinitionIcon :size="18" /><span>Ver cartão</span>
    </button>
</template>

<style scoped>
button.definition-link {
    display: inline-flex; align-items: center; gap: var(--space-1-5);
    color: var(--sub); font-size: var(--font-size-sm); font-weight: 540;
    min-height: var(--control-sm); padding: var(--space-1) var(--space-2);
    margin-inline-start: auto; order: 2; border-radius: var(--radius-md);
}
button.definition-link:hover { color: var(--accent); background: var(--wash) }
@container (max-width: 36rem) {
    .definition-link span { display: none }
}
@media (pointer: coarse) {
    button.definition-link { min-width: 44px; min-height: 44px; justify-content: center }
}
</style>
