<script setup lang="ts">
import { CircleCheck, CircleX, Clock } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Spinner } from '@/components/ui/spinner';
import type { GenerationStatus } from '@/types';

const props = defineProps<{
    status: GenerationStatus;
    label: string;
}>();

const isWorking = computed(
    () => props.status === 'pending' || props.status === 'processing',
);
</script>

<template>
    <Badge
        v-if="status === 'succeeded'"
        variant="outline"
        class="border-emerald-600/40 text-emerald-700 dark:border-emerald-400/40 dark:text-emerald-400"
    >
        <CircleCheck aria-hidden="true" />
        {{ label }}
    </Badge>

    <Badge v-else-if="status === 'failed'" variant="destructive">
        <CircleX aria-hidden="true" />
        {{ label }}
    </Badge>

    <Badge v-else variant="secondary">
        <Spinner v-if="isWorking" class="size-3" aria-hidden="true" />
        <Clock v-else aria-hidden="true" />
        {{ label }}
    </Badge>
</template>
