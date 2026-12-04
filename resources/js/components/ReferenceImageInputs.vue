<script setup lang="ts">
import { ImagePlus, XIcon } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

// Bound rather than written inline: vue-tsc 3.3 loses the v-for scope when a
// component inside the loop has a static attribute containing "//".
const EXAMPLE_URL = 'https://example.com/image.png';

const urls = defineModel<string[]>({ required: true });

const props = defineProps<{
    max: number;
    errors: Record<string, string>;
}>();

function add(): void {
    if (urls.value.length < props.max) {
        urls.value = [...urls.value, ''];
    }
}

function remove(position: number): void {
    urls.value = urls.value.filter((_, index) => index !== position);
}

function update(position: number, value: string | number): void {
    urls.value = urls.value.map((url, index) =>
        index === position ? String(value) : url,
    );
}

function label(position: number): string {
    return `Reference image ${position + 1}`;
}

// Laravel reports errors for list items as "reference_images.0", "reference_images.1", …
function errorFor(position: number): string | undefined {
    return props.errors[`reference_images.${position}`];
}
</script>

<template>
    <fieldset class="grid gap-2">
        <legend class="mb-2 text-sm font-medium">
            Reference images
            <span class="font-normal text-muted-foreground">(optional)</span>
        </legend>
        <p id="reference-images-help" class="text-sm text-muted-foreground">
            Links to images that guide the result. Each one adds 765 input
            tokens to the price.
        </p>

        <div v-for="(url, position) in urls" :key="position" class="grid gap-1">
            <div class="flex gap-2">
                <Input
                    :model-value="url"
                    type="url"
                    name="reference_images[]"
                    :placeholder="EXAMPLE_URL"
                    :aria-label="label(position)"
                    aria-describedby="reference-images-help"
                    :aria-invalid="errorFor(position) ? true : undefined"
                    @update:model-value="(value) => update(position, value)"
                />
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    :aria-label="`Remove ${label(position).toLowerCase()}`"
                    @click="remove(position)"
                >
                    <XIcon />
                </Button>
            </div>
            <InputError :message="errorFor(position)" />
        </div>
        <InputError :message="errors.reference_images" />

        <Button
            type="button"
            variant="outline"
            size="sm"
            class="w-fit"
            :disabled="urls.length >= max"
            @click="add"
        >
            <ImagePlus />
            Add reference image
        </Button>
    </fieldset>
</template>
