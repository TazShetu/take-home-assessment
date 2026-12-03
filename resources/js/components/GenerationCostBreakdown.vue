<script setup lang="ts">
import type { GenerationCostBreakdown } from '@/types';

/**
 * How a finished generation's price adds up, with exact amounts: the price
 * shown elsewhere is rounded, this is what was actually charged.
 */
defineProps<{
    breakdown: GenerationCostBreakdown;
}>();
</script>

<template>
    <details class="group text-sm">
        <summary
            class="w-fit cursor-pointer rounded-sm text-muted-foreground outline-none select-none hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            Cost breakdown
        </summary>

        <table class="mt-2 w-full max-w-md tabular-nums">
            <caption class="sr-only">
                How the price adds up
            </caption>
            <thead class="text-xs text-muted-foreground">
                <tr>
                    <th scope="col" class="pb-1 text-left font-normal">
                        Tokens
                    </th>
                    <th scope="col" class="pb-1 text-right font-normal">
                        Count
                    </th>
                    <th scope="col" class="pb-1 text-right font-normal">
                        Per 1M
                    </th>
                    <th scope="col" class="pb-1 text-right font-normal">
                        Cost
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="line in breakdown.lines" :key="line.label">
                    <th scope="row" class="py-0.5 text-left font-normal">
                        {{ line.label }}
                    </th>
                    <td class="py-0.5 text-right">
                        {{ line.tokens.toLocaleString('en') }}
                    </td>
                    <td class="py-0.5 text-right text-muted-foreground">
                        ${{ line.ratePerMillion }}
                    </td>
                    <td class="py-0.5 text-right">${{ line.cost.usd }}</td>
                </tr>
            </tbody>
            <tfoot class="border-t border-sidebar-border/70">
                <tr>
                    <th
                        scope="row"
                        colspan="3"
                        class="pt-2 text-left font-normal"
                    >
                        Pixelforge's cost
                    </th>
                    <td class="pt-2 text-right">
                        ${{ breakdown.providerCost.usd }}
                    </td>
                </tr>
                <tr>
                    <th scope="row" colspan="3" class="text-left font-normal">
                        Our markup ({{ breakdown.markupPercent }}%)
                    </th>
                    <td class="text-right">${{ breakdown.markup.usd }}</td>
                </tr>
                <tr class="font-medium">
                    <th scope="row" colspan="3" class="text-left">
                        You were charged
                    </th>
                    <td class="text-right">${{ breakdown.price.usd }}</td>
                </tr>
            </tfoot>
        </table>
    </details>
</template>
