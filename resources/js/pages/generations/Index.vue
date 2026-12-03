<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ImagePlus } from '@lucide/vue';
import { computed, onMounted, watch } from 'vue';
import GenerationCard from '@/components/GenerationCard.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/generations';
import type { GenerationListItem, Paginated } from '@/types';

const props = defineProps<{
    generations: Paginated<GenerationListItem>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'History',
                href: index(),
            },
        ],
    },
});

/** How often to check for status changes while something is in progress. */
const POLL_INTERVAL_MS = 3000;

const hasUnfinishedGenerations = computed(() =>
    props.generations.data.some((generation) => !generation.isFinished),
);

// Reloads only the generations, which the server reads from our own
// database, and the balance, which changes when one succeeds. Polling runs
// only while something on this page is unfinished.
const { start: startPolling, stop: stopPolling } = usePoll(
    POLL_INTERVAL_MS,
    { only: ['generations', 'credits'] },
    { autoStart: false },
);

// Started after mounting, so server-side rendering never starts a timer.
onMounted(() => {
    if (hasUnfinishedGenerations.value) {
        startPolling();
    }
});

watch(hasUnfinishedGenerations, (hasUnfinished) => {
    if (hasUnfinished) {
        startPolling();
    } else {
        stopPolling();
    }
});

const hasNewerPage = computed(() => props.generations.current_page > 1);
const hasOlderPage = computed(
    () => props.generations.current_page < props.generations.last_page,
);
</script>

<template>
    <Head title="History" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading
            title="History"
            description="Your generations, newest first. Statuses update on their own."
        />

        <div
            v-if="generations.total === 0"
            class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-sidebar-border/70 p-10 text-center dark:border-sidebar-border"
        >
            <ImagePlus
                class="size-8 text-muted-foreground"
                aria-hidden="true"
            />
            <h2 class="font-medium">No images yet</h2>
            <p class="text-sm text-muted-foreground">
                Describe an image, check its price, and it will show up here.
            </p>
            <Button as-child>
                <Link :href="create()">Generate an image</Link>
            </Button>
        </div>

        <div
            v-else-if="generations.data.length === 0"
            class="flex flex-col items-start gap-3 rounded-xl border border-dashed border-sidebar-border/70 p-6 dark:border-sidebar-border"
        >
            <p class="text-sm text-muted-foreground">
                There is nothing on this page.
            </p>
            <Button variant="outline" as-child>
                <Link :href="index()">Go to your latest generations</Link>
            </Button>
        </div>

        <template v-else>
            <ul class="flex flex-col gap-3">
                <li v-for="generation in generations.data" :key="generation.id">
                    <GenerationCard :generation="generation" />
                </li>
            </ul>

            <nav
                v-if="generations.last_page > 1"
                aria-label="History pages"
                class="flex items-center justify-between gap-4"
            >
                <Button
                    v-if="hasNewerPage"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            index({
                                query: { page: generations.current_page - 1 },
                            })
                        "
                    >
                        Newer
                    </Link>
                </Button>
                <span v-else></span>

                <span class="text-sm text-muted-foreground tabular-nums">
                    Page {{ generations.current_page }} of
                    {{ generations.last_page }}
                </span>

                <Button
                    v-if="hasOlderPage"
                    variant="outline"
                    size="sm"
                    as-child
                >
                    <Link
                        :href="
                            index({
                                query: { page: generations.current_page + 1 },
                            })
                        "
                    >
                        Older
                    </Link>
                </Button>
                <span v-else></span>
            </nav>
        </template>
    </div>
</template>
