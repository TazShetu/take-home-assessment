<script setup lang="ts">
import { Clock3, ImageOff } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import GenerationCostBreakdown from '@/components/GenerationCostBreakdown.vue';
import GenerationStatusBadge from '@/components/GenerationStatusBadge.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import { Spinner } from '@/components/ui/spinner';
import { formatDateTime } from '@/lib/dates';
import type { GenerationListItem } from '@/types';

const props = defineProps<{
    generation: GenerationListItem;
}>();

/** Prompts longer than this start collapsed to three lines. */
const LONG_PROMPT_CHARACTERS = 280;

const showFullPrompt = ref(false);
const isLongPrompt = computed(
    () => [...props.generation.prompt].length > LONG_PROMPT_CHARACTERS,
);

// Pixelforge's link can stop working while the page is open, since it
// expires 24 hours after the image was made. A broken image then falls back
// to a placeholder instead of the browser's broken-image icon.
const imageFailedToLoad = ref(false);
const showImage = computed(
    () => props.generation.imageUrl !== null && !imageFailedToLoad.value,
);

watch(
    () => props.generation.imageUrl,
    () => (imageFailedToLoad.value = false),
);

const referenceImageCount = computed(
    () => props.generation.referenceImages.length,
);
</script>

<template>
    <article
        class="flex flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 sm:flex-row dark:border-sidebar-border"
    >
        <div
            class="aspect-square w-full shrink-0 overflow-hidden rounded-lg bg-muted sm:w-40"
        >
            <a
                v-if="showImage && generation.imageUrl"
                :href="generation.imageUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="block size-full"
            >
                <img
                    :src="generation.imageUrl"
                    alt="Generated image"
                    loading="lazy"
                    class="size-full object-cover"
                    @error="imageFailedToLoad = true"
                />
            </a>

            <div
                v-else
                class="flex size-full flex-col items-center justify-center gap-2 p-3 text-center text-xs text-muted-foreground"
            >
                <template v-if="!generation.isFinished">
                    <Spinner class="size-5" />
                    <span>{{ generation.statusLabel }}…</span>
                </template>
                <template v-else-if="generation.imageExpired">
                    <Clock3 class="size-5" aria-hidden="true" />
                    <span>Image expired</span>
                    <span>Pixelforge keeps images for 24 hours.</span>
                </template>
                <template v-else-if="imageFailedToLoad">
                    <ImageOff class="size-5" aria-hidden="true" />
                    <span>Image unavailable</span>
                    <span>Pixelforge keeps images for 24 hours.</span>
                </template>
                <template v-else>
                    <ImageOff class="size-5" aria-hidden="true" />
                    <span>No image</span>
                </template>
            </div>
        </div>

        <div class="flex min-w-0 flex-1 flex-col gap-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <GenerationStatusBadge
                    :status="generation.status"
                    :label="generation.statusLabel"
                />
                <time
                    v-if="generation.createdAt"
                    :datetime="generation.createdAt"
                    class="text-xs text-muted-foreground"
                >
                    {{ formatDateTime(generation.createdAt) }}
                </time>
            </div>

            <!-- Plain text interpolation: the prompt can never become HTML. -->
            <p
                class="text-sm break-words whitespace-pre-line"
                :class="{ 'line-clamp-3': isLongPrompt && !showFullPrompt }"
            >
                {{ generation.prompt }}
            </p>
            <button
                v-if="isLongPrompt"
                type="button"
                class="w-fit text-xs text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                :aria-expanded="showFullPrompt"
                @click="showFullPrompt = !showFullPrompt"
            >
                {{ showFullPrompt ? 'Show less' : 'Show the full prompt' }}
            </button>

            <p class="text-xs text-muted-foreground">
                {{ generation.sizeLabel }} · {{ generation.qualityLabel }}
                quality
                <template v-if="referenceImageCount > 0">
                    · {{ referenceImageCount }} reference
                    {{ referenceImageCount === 1 ? 'image' : 'images' }}
                </template>
            </p>

            <p class="text-xs text-muted-foreground">
                Estimate: about
                <MoneyAmount :money="generation.estimatedPrice" />, at most
                <MoneyAmount :money="generation.maxPrice" />
            </p>

            <p
                v-if="generation.status === 'succeeded' && generation.price"
                class="text-sm font-medium"
            >
                Charged <MoneyAmount :money="generation.price" />
            </p>
            <p v-else-if="generation.status === 'failed'" class="text-sm">
                Not charged
            </p>
            <p v-else class="text-sm text-muted-foreground">
                You'll be charged the actual cost only if it succeeds.
            </p>

            <p
                v-if="generation.failureMessage"
                class="text-sm text-destructive"
            >
                {{ generation.failureMessage }}
            </p>

            <GenerationCostBreakdown
                v-if="generation.costBreakdown"
                :breakdown="generation.costBreakdown"
            />
        </div>
    </article>
</template>
