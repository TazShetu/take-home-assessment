<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { create, index } from '@/routes/generations';
import type { GenerationListItem } from '@/types';

defineProps<{
    generations: GenerationListItem[];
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
</script>

<template>
    <Head title="History" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading
            title="History"
            description="Your generations, newest first."
        />

        <div
            v-if="generations.length === 0"
            class="flex flex-col items-start gap-3 rounded-xl border border-dashed border-sidebar-border/70 p-6 dark:border-sidebar-border"
        >
            <p class="text-sm text-muted-foreground">
                You haven't generated any images yet.
            </p>
            <Button as-child>
                <Link :href="create()">Generate an image</Link>
            </Button>
        </div>

        <ul v-else class="flex flex-col gap-3">
            <li
                v-for="generation in generations"
                :key="generation.id"
                class="flex flex-col gap-1 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
            >
                <div class="flex items-start justify-between gap-4">
                    <p class="line-clamp-2 text-sm">{{ generation.prompt }}</p>
                    <span class="shrink-0 text-xs font-medium">
                        {{ generation.statusLabel }}
                    </span>
                </div>
                <p class="text-xs text-muted-foreground tabular-nums">
                    {{ generation.sizeLabel }} · {{ generation.qualityLabel }} ·
                    about {{ generation.estimatedPrice }}, at most
                    {{ generation.maxPrice }}
                    <template v-if="generation.price !== null">
                        · charged {{ generation.price }}
                    </template>
                </p>
                <p
                    v-if="generation.errorMessage"
                    class="text-xs text-destructive"
                >
                    {{ generation.errorMessage }}
                </p>
            </li>
        </ul>
    </div>
</template>
