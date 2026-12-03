<script setup lang="ts">
import { Form, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { randomUuid } from '@/lib/uuid';
import { store } from '@/routes/credits/purchases';

const page = usePage();
const packs = computed(() => page.props.credits?.packs ?? []);

const open = ref(false);
const selectedPack = ref<number | null>(null);

// A new key each time the dialog opens. A double click, or a retry after a
// network error, sends the same key again and is credited only once.
const purchaseKey = ref('');

const selectedLabel = computed(
    () =>
        packs.value.find((pack) => pack.usd === selectedPack.value)?.label ??
        '',
);

function handleOpenChange(isOpen: boolean): void {
    open.value = isOpen;

    if (isOpen) {
        purchaseKey.value = randomUuid();
        // Start on the middle pack.
        selectedPack.value =
            packs.value[Math.floor(packs.value.length / 2)]?.usd ?? null;
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="handleOpenChange">
        <DialogTrigger as-child>
            <slot />
        </DialogTrigger>
        <DialogContent>
            <!-- Keep the page's state, such as a prompt being written. -->
            <Form
                v-bind="store.form()"
                :options="{ preserveScroll: true, preserveState: true }"
                class="space-y-6"
                v-slot="{ errors, processing }"
                @success="open = false"
            >
                <DialogHeader>
                    <DialogTitle>Buy credits</DialogTitle>
                    <DialogDescription>
                        Credits are US dollars. This is a test app, so nothing
                        is paid.
                    </DialogDescription>
                </DialogHeader>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Pack</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="pack in packs"
                            :key="pack.usd"
                            class="flex cursor-pointer items-center gap-2 rounded-md border border-input px-3 py-2 text-sm transition-colors has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                        >
                            <input
                                v-model="selectedPack"
                                type="radio"
                                name="pack"
                                :value="pack.usd"
                                class="accent-primary"
                            />
                            {{ pack.label }}
                        </label>
                    </div>
                    <InputError :message="errors.pack" />
                    <InputError :message="errors.purchase_key" />
                </fieldset>

                <input type="hidden" name="purchase_key" :value="purchaseKey" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>

                    <Button
                        type="submit"
                        data-test="buy-credits-submit"
                        :disabled="processing || selectedPack === null"
                    >
                        Add {{ selectedLabel }}
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
