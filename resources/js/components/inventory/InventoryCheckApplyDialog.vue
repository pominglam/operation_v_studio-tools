<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';

const props = defineProps<{
    open: boolean;
    busy?: boolean;
    pullShopify: boolean;
    pushShopify: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:pullShopify', value: boolean): void;
    (e: 'update:pushShopify', value: boolean): void;
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();

function onKeyDown(e: KeyboardEvent): void {
    if (!props.open) return;
    if (e.key === 'Escape') emit('cancel');
}

onMounted(() => {
    window.addEventListener('keydown', onKeyDown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeyDown);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="inventory-check-apply-title"
            @click.self="emit('cancel')"
        >
            <div class="w-full max-w-lg rounded-lg bg-white p-4 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div id="inventory-check-apply-title" class="text-sm font-semibold text-slate-900">
                            Apply inventory check
                        </div>
                        <p class="mt-1 text-sm text-slate-600">
                            Updates ERP for matched lines in this session only (quantity and/or name per your
                            toolbar choices). Shopify steps below are optional.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100"
                        :disabled="busy"
                        @click="emit('cancel')"
                    >
                        Close
                    </button>
                </div>

                <div class="mt-4 space-y-3 rounded-md border border-slate-200 bg-slate-50/80 p-3 text-sm text-slate-800">
                    <label class="flex cursor-pointer items-start gap-2">
                        <input
                            :checked="pullShopify"
                            type="checkbox"
                            class="mt-0.5 h-4 w-4 rounded border-slate-300"
                            :disabled="busy"
                            @change="
                                emit('update:pullShopify', ($event.target as HTMLInputElement).checked)
                            "
                        />
                        <span>
                            <span class="font-medium text-slate-900"
                                >Get latest quantity from Shopify before applying</span
                            >
                            <span class="mt-0.5 block text-xs text-slate-600">
                                Refreshes ERP available qty from Shopify first (respects hold). Helps increment
                                mode use a current baseline.
                            </span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-2">
                        <input
                            :checked="pushShopify"
                            type="checkbox"
                            class="mt-0.5 h-4 w-4 rounded border-slate-300"
                            :disabled="busy"
                            @change="
                                emit('update:pushShopify', ($event.target as HTMLInputElement).checked)
                            "
                        />
                        <span>
                            <span class="font-medium text-slate-900"
                                >Push updated quantities to Shopify after applying</span
                            >
                            <span class="mt-0.5 block text-xs text-slate-600">
                                Writes sellable qty (available minus hold) to the default Shopify location.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="mt-4 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                        :disabled="busy"
                        @click="emit('cancel')"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        data-testid="inventory-check-apply-confirm"
                        :disabled="busy"
                        @click="emit('confirm')"
                    >
                        {{ busy ? 'Applying…' : 'Apply quantities' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
