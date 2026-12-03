<script setup lang="ts">
import { Form, Head, useHttp, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BuyCreditsModal from '@/components/BuyCreditsModal.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import MoneyAmount from '@/components/MoneyAmount.vue';
import ReferenceImageInputs from '@/components/ReferenceImageInputs.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { create, estimate, store } from '@/routes/generations';
import type { EstimateRequest, PriceEstimate, SelectOption } from '@/types';

const props = defineProps<{
    sizes: SelectOption[];
    qualities: SelectOption[];
    maxPromptLength: number;
    maxReferenceImages: number;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Generate',
                href: create(),
            },
        ],
    },
});

const ESTIMATE_DELAY_MS = 300;

/** Pixelforge's test keywords, so reviewers can try every outcome. */
const TESTING_KEYWORDS = [
    { keyword: '[succeed]', effect: 'Never fails at random.' },
    {
        keyword: '[fail]',
        effect: 'Accepted, then fails while generating. Not charged.',
    },
    {
        keyword: '[blocked]',
        effect: 'Rejected at once by the content policy. Not charged.',
    },
    {
        keyword: '[overloaded]',
        effect: 'Pixelforge is always busy. We retry for about a minute, then give up. Not charged.',
    },
    { keyword: '[slow]', effect: 'Takes 60–90 seconds instead of 5–30.' },
    {
        keyword: '[duplicate]',
        effect: 'Every webhook arrives twice. Still charged once.',
    },
];

const prompt = ref('');
const size = ref('1024x1024');
const quality = ref('medium');
const referenceImages = ref<string[]>([]);

// Pixelforge counts Unicode characters. JavaScript's `length` counts UTF-16
// units, so an emoji would count as two; spreading the string counts it once.
const promptLength = computed(() => [...prompt.value].length);
const hasPrompt = computed(() => prompt.value.trim() !== '');
const filledReferenceImageCount = computed(
    () => referenceImages.value.filter((url) => url.trim() !== '').length,
);

// The price is always worked out on the server, by the same code that
// records it, so the page and the database can never disagree.
const estimateRequest = useHttp<EstimateRequest, PriceEstimate>({
    prompt: '',
    size: size.value,
    quality: quality.value,
    reference_image_count: 0,
});
const estimateFailed = ref(false);
const currentEstimate = computed(() =>
    hasPrompt.value ? estimateRequest.response : null,
);

// From the first character until the first price arrives, including the
// short pause before the request starts. Not after an error, which shows
// instead.
const isWaitingForFirstEstimate = computed(
    () =>
        hasPrompt.value &&
        currentEstimate.value === null &&
        !estimateFailed.value &&
        !estimateRequest.hasErrors,
);

// The price on screen belongs to the previous prompt until the new one lands.
const isRefreshingEstimate = computed(
    () => currentEstimate.value !== null && estimateRequest.processing,
);

const page = usePage();
const credits = computed(() => page.props.credits);

// Only a hint, so the button can be disabled early: the server checks the
// balance again under a lock when the generation is created. Comparing the
// exact decimal strings as numbers is precise enough for that.
const exceedsAvailableCredit = computed(
    () =>
        currentEstimate.value !== null &&
        credits.value !== null &&
        Number(currentEstimate.value.maximum.usd) >
            Number(credits.value.available.usd),
);

let estimateTimer: ReturnType<typeof setTimeout> | undefined;

function requestEstimate(): void {
    estimateRequest.prompt = prompt.value;
    estimateRequest.size = size.value;
    estimateRequest.quality = quality.value;
    estimateRequest.reference_image_count = filledReferenceImageCount.value;

    // Only the newest answer matters, so drop any request still running.
    estimateRequest.cancel();

    estimateRequest
        .post(estimate.url(), {
            onSuccess: () => (estimateFailed.value = false),
            onHttpException: () => {
                estimateFailed.value = true;
            },
            onNetworkError: () => {
                estimateFailed.value = true;
            },
        })
        .catch(() => {
            // Shown through the callbacks above. A cancelled request has
            // already been replaced by a newer one.
        });
}

watch([prompt, size, quality, filledReferenceImageCount], () => {
    clearTimeout(estimateTimer);

    if (!hasPrompt.value) {
        estimateRequest.cancel();

        return;
    }

    estimateTimer = setTimeout(requestEstimate, ESTIMATE_DELAY_MS);
});

onBeforeUnmount(() => clearTimeout(estimateTimer));

function addKeyword(keyword: string): void {
    const promptSoFar = prompt.value.trimEnd();

    prompt.value = promptSoFar === '' ? keyword : `${promptSoFar} ${keyword}`;
}

function tokenRange(tokens: number, maxTokens: number): string {
    return tokens === maxTokens
        ? tokens.toLocaleString()
        : `${tokens.toLocaleString()}–${maxTokens.toLocaleString()}`;
}
</script>

<template>
    <Head title="Generate" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
        <Heading
            title="Generate an image"
            description="Describe the image you want. You'll see the price before you submit."
        />

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <Form
                v-bind="store.form()"
                class="flex flex-col gap-6"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="prompt">Prompt</Label>
                    <textarea
                        id="prompt"
                        v-model="prompt"
                        name="prompt"
                        rows="6"
                        required
                        placeholder="A lighthouse on a cliff at sunset, painted in oils"
                        aria-describedby="prompt-length"
                        :aria-invalid="errors.prompt ? true : undefined"
                        class="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm dark:bg-input/30 dark:aria-invalid:ring-destructive/40"
                    ></textarea>
                    <div class="flex items-start justify-between gap-4">
                        <InputError :message="errors.prompt" />
                        <span
                            id="prompt-length"
                            class="ml-auto text-xs text-muted-foreground tabular-nums"
                            :class="{
                                'text-destructive':
                                    promptLength > maxPromptLength,
                            }"
                        >
                            {{ promptLength.toLocaleString() }} /
                            {{ maxPromptLength.toLocaleString() }}
                            <span class="sr-only">characters</span>
                        </span>
                    </div>
                </div>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Size</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="option in sizes"
                            :key="option.value"
                            class="flex cursor-pointer items-center gap-2 rounded-md border border-input px-3 py-2 text-sm transition-colors has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                        >
                            <input
                                v-model="size"
                                type="radio"
                                name="size"
                                :value="option.value"
                                class="accent-primary"
                            />
                            {{ option.label }}
                        </label>
                    </div>
                    <InputError :message="errors.size" />
                </fieldset>

                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-sm font-medium">Quality</legend>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label
                            v-for="option in qualities"
                            :key="option.value"
                            class="flex cursor-pointer items-center gap-2 rounded-md border border-input px-3 py-2 text-sm transition-colors has-checked:border-primary has-checked:bg-accent has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50"
                        >
                            <input
                                v-model="quality"
                                type="radio"
                                name="quality"
                                :value="option.value"
                                class="accent-primary"
                            />
                            {{ option.label }}
                        </label>
                    </div>
                    <InputError :message="errors.quality" />
                </fieldset>

                <ReferenceImageInputs
                    v-model="referenceImages"
                    :max="maxReferenceImages"
                    :errors="errors"
                />

                <div class="grid gap-2">
                    <div class="flex flex-wrap items-center gap-4">
                        <Button
                            type="submit"
                            :disabled="
                                processing ||
                                !hasPrompt ||
                                exceedsAvailableCredit
                            "
                            data-test="generate-button"
                        >
                            Generate
                        </Button>
                        <span
                            v-if="currentEstimate"
                            class="text-sm text-muted-foreground transition-opacity"
                            :class="{ 'opacity-60': isRefreshingEstimate }"
                        >
                            About {{ currentEstimate.typical.display }}, at most
                            {{ currentEstimate.maximum.display }}
                        </span>
                        <Skeleton
                            v-else-if="isWaitingForFirstEstimate"
                            class="h-4 w-44"
                            aria-hidden="true"
                        />
                    </div>

                    <p
                        v-if="credits"
                        class="text-sm text-muted-foreground"
                        data-test="available-credit"
                    >
                        You have
                        <MoneyAmount :money="credits.available" /> available.
                        <span
                            v-if="exceedsAvailableCredit"
                            class="text-destructive"
                        >
                            This image could cost more than that.
                        </span>
                    </p>

                    <div
                        v-if="errors.credits || exceedsAvailableCredit"
                        class="flex flex-wrap items-center gap-3"
                    >
                        <InputError :message="errors.credits" />
                        <!-- The dialog renders outside this form, so its own form is not nested. -->
                        <BuyCreditsModal>
                            <Button type="button" variant="outline" size="sm">
                                Buy credits
                            </Button>
                        </BuyCreditsModal>
                    </div>
                </div>
            </Form>

            <aside
                class="flex h-fit flex-col gap-4 rounded-xl border border-sidebar-border/70 p-4 lg:sticky lg:top-4 dark:border-sidebar-border"
            >
                <div>
                    <h2 class="text-sm font-medium text-muted-foreground">
                        Price
                    </h2>

                    <!--
                        Only the price is read aloud when it changes, not the whole panel.
                        aria-busy holds the announcement until the newest price arrives.
                    -->
                    <div
                        aria-live="polite"
                        aria-atomic="true"
                        :aria-busy="estimateRequest.processing"
                    >
                        <p v-if="!hasPrompt" class="mt-2 text-sm">
                            Write a prompt to see the price.
                        </p>

                        <div
                            v-else-if="currentEstimate"
                            class="transition-opacity"
                            :class="{ 'opacity-60': isRefreshingEstimate }"
                        >
                            <p
                                class="mt-1 text-2xl font-semibold tabular-nums"
                                :title="`${currentEstimate.typical.usd} USD`"
                            >
                                About {{ currentEstimate.typical.display }}
                            </p>
                            <p
                                class="text-sm text-muted-foreground tabular-nums"
                                :title="`${currentEstimate.maximum.usd} USD`"
                            >
                                At most {{ currentEstimate.maximum.display }}
                            </p>
                        </div>

                        <div
                            v-else-if="isWaitingForFirstEstimate"
                            class="mt-2 grid gap-2"
                            data-test="estimate-skeleton"
                        >
                            <Skeleton class="h-8 w-40" aria-hidden="true" />
                            <Skeleton class="h-4 w-28" aria-hidden="true" />
                            <span class="sr-only">Working out the price…</span>
                        </div>

                        <InputError
                            v-if="hasPrompt"
                            class="mt-2"
                            :message="estimateRequest.errors.prompt"
                        />
                        <p
                            v-if="hasPrompt && estimateFailed"
                            class="mt-2 text-sm text-destructive"
                        >
                            We couldn't update the price. Keep typing to try
                            again.
                        </p>
                    </div>
                </div>

                <div
                    v-if="isWaitingForFirstEstimate"
                    class="grid gap-2"
                    aria-hidden="true"
                >
                    <Skeleton class="h-4 w-full" />
                    <Skeleton class="h-4 w-full" />
                    <Skeleton class="h-4 w-3/4" />
                </div>

                <table
                    v-if="currentEstimate"
                    class="w-full text-sm tabular-nums transition-opacity"
                    :class="{ 'opacity-60': isRefreshingEstimate }"
                >
                    <caption class="sr-only">
                        Tokens and rates behind the price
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
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="line in currentEstimate.lines"
                            :key="line.label"
                        >
                            <th
                                scope="row"
                                class="py-0.5 text-left font-normal"
                            >
                                {{ line.label }}
                            </th>
                            <td class="py-0.5 text-right">
                                {{ tokenRange(line.tokens, line.maxTokens) }}
                            </td>
                            <td class="py-0.5 text-right text-muted-foreground">
                                ${{ line.ratePerMillion }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="border-t border-sidebar-border/70">
                        <tr>
                            <th scope="row" class="pt-2 text-left font-normal">
                                Pixelforge cost
                            </th>
                            <td colspan="2" class="pt-2 text-right">
                                {{
                                    currentEstimate.providerCost.typical.display
                                }}
                                –
                                {{
                                    currentEstimate.providerCost.maximum.display
                                }}
                            </td>
                        </tr>
                        <tr>
                            <th scope="row" class="text-left font-normal">
                                Our markup
                            </th>
                            <td colspan="2" class="text-right">
                                +{{ currentEstimate.markupPercent }}%
                            </td>
                        </tr>
                    </tfoot>
                </table>

                <p
                    class="border-t border-sidebar-border/70 pt-4 text-xs text-muted-foreground"
                >
                    You pay Pixelforge's cost + 25%. Text and reasoning tokens
                    are only known once the image is made, so you're charged the
                    actual cost, and only if the image succeeds. Failed
                    generations are free.
                </p>

                <details
                    class="border-t border-sidebar-border/70 pt-4 text-sm"
                    data-test="testing-tips"
                >
                    <summary
                        class="w-fit cursor-pointer rounded-sm font-medium outline-none select-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    >
                        Testing tips
                    </summary>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Pixelforge reacts to these keywords anywhere in the
                        prompt. They still count as prompt text. Click one to
                        add it.
                    </p>
                    <dl class="mt-2 grid gap-2 text-xs">
                        <div
                            v-for="tip in TESTING_KEYWORDS"
                            :key="tip.keyword"
                            class="grid gap-0.5"
                        >
                            <dt>
                                <button
                                    type="button"
                                    class="rounded bg-muted px-1.5 py-0.5 font-mono outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    @click="addKeyword(tip.keyword)"
                                >
                                    {{ tip.keyword }}
                                </button>
                            </dt>
                            <dd class="text-muted-foreground">
                                {{ tip.effect }}
                            </dd>
                        </div>
                    </dl>
                </details>
            </aside>
        </div>
    </div>
</template>
