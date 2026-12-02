<script setup lang="ts">
import { computed } from 'vue';
import { strongsSegments } from '@/lib/strongs';

const props = defineProps<{ text: string }>();
defineEmits<{ open: [code: string] }>();

const segments = computed(() => strongsSegments(props.text));
</script>

<template>
    <template v-for="(segment, index) in segments" :key="index">
        <button
            v-if="segment.code"
            type="button"
            class="strongs-link"
            :aria-label="`Open Strong's ${segment.code} in the concordance`"
            @click="$emit('open', segment.code)"
        >
            {{ segment.text }}
        </button>
        <template v-else>{{ segment.text }}</template>
    </template>
</template>

<style scoped>
.strongs-link {
    color: inherit;
    font: inherit;
    text-decoration: underline dotted;
    text-underline-offset: 3px;
    cursor: pointer;
}
.strongs-link:hover {
    text-decoration-style: solid;
}
.strongs-link:focus-visible {
    outline: 2px solid currentColor;
    outline-offset: 2px;
    border-radius: 2px;
}
</style>
