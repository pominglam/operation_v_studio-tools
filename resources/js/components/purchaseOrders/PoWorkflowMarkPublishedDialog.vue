<script setup lang="ts">
const props = defineProps<{
    open: boolean;
    productCount: number;
    busy: boolean;
}>();

const emit = defineEmits<{
    (e: 'cancel'): void;
    (e: 'confirmMarkOnly'): void;
    (e: 'confirmMarkAndPush'): void;
}>();
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="po-mark-published-title"
            @click.self="emit('cancel')"
        >
            <div class="w-full max-w-lg rounded-lg bg-white shadow-xl">
                <div class="border-b border-slate-200 px-4 py-3">
                    <div id="po-mark-published-title" class="text-sm font-semibold text-slate-900">
                        Mark products published on Shopify
                    </div>
                    <div class="mt-1 text-sm text-slate-600">
                        Sets
                        <span class="font-semibold text-slate-900">published_on_shopify</span>
                        in the ERP for
                        <span class="font-semibold text-slate-900">{{ productCount }}</span>
                        product(s) on this PO. Closed store-preorder kits that already have a
                        received PO also drop the
                        <span class="font-semibold text-slate-900">sp:store-preorder</span>
                        tag so stocked units show Add to cart (not Preorder closed). Other Shopify
                        publish fields still wait until you push.
                    </div>
                </div>

                <div class="px-4 py-3 text-sm text-slate-700">
                    Choose <span class="font-medium">Mark only</span> to update the ERP flag (and
                    graduate closed+received store preorders), or
                    <span class="font-medium">Mark and push to Shopify</span> to mark first, then
                    open the same push dialog as the Products grid (you pick which fields to sync).
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-200 px-4 py-3">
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
                        class="rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50 disabled:opacity-50"
                        :disabled="busy || productCount === 0"
                        data-testid="po-mark-published-only"
                        @click="emit('confirmMarkOnly')"
                    >
                        {{ busy ? 'Working…' : 'Mark only' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="busy || productCount === 0"
                        data-testid="po-mark-published-and-push"
                        @click="emit('confirmMarkAndPush')"
                    >
                        {{ busy ? 'Working…' : 'Mark and push to Shopify' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
