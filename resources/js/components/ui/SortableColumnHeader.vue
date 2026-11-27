<script setup lang="ts">
defineProps<{
    label: string;
    indicator: string;
    active: boolean;
    align?: 'left' | 'right';
}>();

defineEmits<{
    (e: 'sort'): void;
}>();
</script>

<template>
    <th class="px-3 py-2 font-medium" :class="align === 'right' ? 'text-right' : 'text-left'">
        <button
            type="button"
            class="inline-flex max-w-full items-center gap-0.5 hover:text-slate-900"
            :class="active ? 'text-slate-900' : 'text-slate-600'"
            @click="$emit('sort')"
        >
            <span>{{ label }}</span>
            <span class="tabular-nums text-slate-400">{{ indicator }}</span>
        </button>
    </th>
</template>
