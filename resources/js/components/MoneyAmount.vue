<script setup lang="ts">
import type { Money } from '@/types';

/**
 * An amount rounded for reading. Hovering shows the exact amount, which is
 * what is stored and charged.
 */
defineProps<{
    money: Money;
}>();
</script>

<template>
    <span class="tabular-nums" :title="`${money.usd} USD`">{{
        money.display
    }}</span>
</template>
