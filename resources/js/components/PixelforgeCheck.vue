<script setup lang="ts">
import { CircleCheck, CircleX } from '@lucide/vue';
import { computed } from 'vue';
import type { PixelforgeComparison } from '@/types/reports';

const props = defineProps<{
    /** Null when Pixelforge's usage could not be loaded. */
    comparison: PixelforgeComparison | null;
    /** How many generations we recorded for the same period. */
    ourGenerations: number;
}>();

/** The exact difference without its sign, which the wording carries instead. */
const differenceSize = computed(
    () => props.comparison?.difference.usd.replace(/^-/, '') ?? '',
);

const pixelforgeBilledMore = computed(
    () => !props.comparison?.difference.usd.startsWith('-'),
);

// Shown even when the cost matches: it is how we would notice Pixelforge
// counting generations differently from us.
const countsDiffer = computed(
    () =>
        props.comparison !== null &&
        props.comparison.generations !== props.ourGenerations,
);
</script>

<template>
    <span v-if="comparison === null" class="text-muted-foreground">
        <span aria-hidden="true">—</span>
        <span class="sr-only">Not available</span>
    </span>
    <span v-else class="grid gap-0.5">
        <span
            v-if="comparison.matches"
            class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400"
        >
            <CircleCheck class="size-4" aria-hidden="true" />
            Matches
        </span>
        <template v-else>
            <span
                class="inline-flex items-center gap-1 font-medium text-destructive"
            >
                <CircleX class="size-4" aria-hidden="true" />
                Differs
            </span>
            <span class="font-normal text-destructive">
                Pixelforge billed ${{ differenceSize }}
                {{ pixelforgeBilledMore ? 'more' : 'less' }}
            </span>
        </template>
        <span v-if="countsDiffer" class="font-normal text-muted-foreground">
            Pixelforge counts {{ comparison.generations }}
            {{ comparison.generations === 1 ? 'generation' : 'generations' }}
        </span>
    </span>
</template>
