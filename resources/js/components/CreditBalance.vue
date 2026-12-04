<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BuyCreditsModal from '@/components/BuyCreditsModal.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Button } from '@/components/ui/button';

const page = usePage();
const credits = computed(() => page.props.credits);

// Unfinished generations hold back their maximum price until they finish.
const hasReservations = computed(
    () =>
        credits.value !== null &&
        credits.value.available.usd !== credits.value.balance.usd,
);
</script>

<template>
    <div
        v-if="credits"
        class="grid gap-2 rounded-lg border border-sidebar-border/70 p-3 text-sm group-data-[collapsible=icon]:hidden dark:border-sidebar-border"
        data-test="credit-balance"
    >
        <div class="flex items-baseline justify-between gap-2">
            <span class="text-muted-foreground">Balance</span>
            <MoneyAmount :money="credits.balance" class="font-medium" />
        </div>
        <p v-if="hasReservations" class="text-xs text-muted-foreground">
            <MoneyAmount :money="credits.available" /> available while
            generations finish.
        </p>
        <BuyCreditsModal>
            <Button variant="outline" size="sm" class="w-full">
                Buy credits
            </Button>
        </BuyCreditsModal>
    </div>
</template>
