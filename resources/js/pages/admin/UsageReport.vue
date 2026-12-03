<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, CircleAlert } from '@lucide/vue';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import PixelforgeCheck from '@/components/PixelforgeCheck.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usage } from '@/routes/admin';
import type { UsageReport } from '@/types/reports';

defineProps<{
    report: UsageReport;
    maxRangeDays: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usage report',
                href: usage(),
            },
        ],
    },
});

/** Dates (YYYY-MM-DD) of the days whose per-user rows are showing. */
const expandedDates = ref<Set<string>>(new Set());

function isExpanded(date: string): boolean {
    return expandedDates.value.has(date);
}

function toggleDay(date: string): void {
    // A new Set each time, so the change is picked up reliably.
    const next = new Set(expandedDates.value);

    if (next.has(date)) {
        next.delete(date);
    } else {
        next.add(date);
    }

    expandedDates.value = next;
}
</script>

<template>
    <Head title="Usage report" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading
            title="Usage report"
            description="Credit spend, Pixelforge's cost and profit per UTC day. A generation counts on the day it completed, as Pixelforge bills it."
        />

        <Form
            v-bind="usage.form()"
            class="flex flex-col gap-3"
            v-slot="{ errors, processing }"
        >
            <div class="flex flex-wrap items-start gap-4">
                <div class="grid gap-2">
                    <Label for="start">From (UTC)</Label>
                    <Input
                        id="start"
                        name="start"
                        type="date"
                        :default-value="report.startDate"
                        required
                    />
                    <InputError :message="errors.start" />
                </div>

                <div class="grid gap-2">
                    <Label for="end">To (UTC)</Label>
                    <Input
                        id="end"
                        name="end"
                        type="date"
                        :default-value="report.endDate"
                        required
                    />
                    <InputError :message="errors.end" />
                </div>

                <Button type="submit" class="mt-5.5" :disabled="processing">
                    Show
                </Button>
            </div>

            <p class="text-sm text-muted-foreground">
                Both days are included. A range can span at most
                {{ maxRangeDays }} days.
            </p>
        </Form>

        <Alert v-if="!report.pixelforgeAvailable" variant="destructive">
            <CircleAlert aria-hidden="true" />
            <AlertTitle>Pixelforge comparison unavailable</AlertTitle>
            <AlertDescription>
                Pixelforge's usage could not be loaded, so the check against its
                billing is skipped. Our own numbers are still shown below.
            </AlertDescription>
        </Alert>

        <p class="text-sm text-muted-foreground">
            Pixelforge's numbers are reused for up to 5 minutes, so today's
            newest generations can briefly differ.
        </p>

        <div
            v-if="report.days.length === 0"
            class="rounded-xl border border-dashed border-sidebar-border/70 p-10 text-center text-sm text-muted-foreground dark:border-sidebar-border"
        >
            No usage between {{ report.startDate }} and {{ report.endDate }}.
        </div>

        <div
            v-else
            class="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
        >
            <table class="w-full text-sm tabular-nums">
                <caption class="sr-only">
                    Usage per UTC day, from
                    {{ report.startDate }}
                    to
                    {{ report.endDate }}
                </caption>
                <thead class="text-xs text-muted-foreground">
                    <tr class="border-b border-sidebar-border/70">
                        <th scope="col" class="px-4 py-2 text-left font-normal">
                            Day (UTC)
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-2 text-right font-normal"
                        >
                            Generations
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-2 text-right font-normal"
                        >
                            Credit spend
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-2 text-right font-normal"
                        >
                            Pixelforge cost (ours)
                        </th>
                        <th
                            scope="col"
                            class="px-4 py-2 text-right font-normal"
                        >
                            Profit
                        </th>
                        <th scope="col" class="px-4 py-2 text-left font-normal">
                            Pixelforge check
                        </th>
                    </tr>
                </thead>

                <tbody
                    v-for="day in report.days"
                    :key="day.date"
                    class="border-b border-sidebar-border/70 last:border-b-0"
                >
                    <tr>
                        <th scope="row" class="px-4 py-2 text-left font-normal">
                            <button
                                type="button"
                                class="flex items-center gap-1.5 rounded-sm hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                :aria-expanded="isExpanded(day.date)"
                                @click="toggleDay(day.date)"
                            >
                                <ChevronDown
                                    v-if="isExpanded(day.date)"
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <ChevronRight
                                    v-else
                                    class="size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                {{ day.date }}
                                <span class="sr-only">, users</span>
                            </button>
                        </th>
                        <td class="px-4 py-2 text-right">
                            {{ day.totals.generations }}
                        </td>
                        <td class="px-4 py-2 text-right">
                            <MoneyAmount :money="day.totals.spend" />
                        </td>
                        <td class="px-4 py-2 text-right">
                            <MoneyAmount :money="day.totals.providerCost" />
                        </td>
                        <td class="px-4 py-2 text-right">
                            <MoneyAmount :money="day.totals.profit" />
                        </td>
                        <td class="px-4 py-2">
                            <PixelforgeCheck
                                :comparison="day.pixelforge"
                                :our-generations="day.totals.generations"
                            />
                        </td>
                    </tr>

                    <template v-if="isExpanded(day.date)">
                        <tr
                            v-for="user in day.users"
                            :key="user.userId ?? 'deleted-user'"
                            class="bg-muted/40"
                        >
                            <th
                                scope="row"
                                class="py-1.5 pr-4 pl-11 text-left font-normal"
                            >
                                {{ user.name }}
                                <span
                                    v-if="user.email"
                                    class="ml-1 text-muted-foreground"
                                >
                                    {{ user.email }}
                                </span>
                            </th>
                            <td class="px-4 py-1.5 text-right">
                                {{ user.amounts.generations }}
                            </td>
                            <td class="px-4 py-1.5 text-right">
                                <MoneyAmount :money="user.amounts.spend" />
                            </td>
                            <td class="px-4 py-1.5 text-right">
                                <MoneyAmount
                                    :money="user.amounts.providerCost"
                                />
                            </td>
                            <td class="px-4 py-1.5 text-right">
                                <MoneyAmount :money="user.amounts.profit" />
                            </td>
                            <td class="px-4 py-1.5"></td>
                        </tr>
                    </template>
                </tbody>

                <tfoot class="border-t border-sidebar-border/70 font-medium">
                    <tr>
                        <th scope="row" class="px-4 py-2 text-left">Total</th>
                        <td class="px-4 py-2 text-right">
                            {{ report.totals.generations }}
                        </td>
                        <td class="px-4 py-2 text-right">
                            <MoneyAmount :money="report.totals.spend" />
                        </td>
                        <td class="px-4 py-2 text-right">
                            <MoneyAmount :money="report.totals.providerCost" />
                        </td>
                        <td class="px-4 py-2 text-right">
                            <MoneyAmount :money="report.totals.profit" />
                        </td>
                        <td class="px-4 py-2">
                            <PixelforgeCheck
                                :comparison="report.pixelforgeTotal"
                                :our-generations="report.totals.generations"
                            />
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</template>
