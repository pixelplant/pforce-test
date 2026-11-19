<script setup lang="ts">
import type { Generation } from '@/types';

/** Estimated range until final; then the actual charge (always $0 for failures). */
defineProps<{ generation: Generation }>();
</script>

<template>
    <div class="text-sm tabular-nums">
        <template v-if="generation.charge">
            <span
                class="font-medium"
                :title="`Exact: $${generation.charge.usd}`"
                >{{ generation.charge.display }}</span
            >
            <span
                v-if="generation.status === 'failed'"
                class="text-muted-foreground"
            >
                · not charged</span
            >
            <div
                v-else
                class="text-xs text-muted-foreground"
                title="What we estimated before you submitted"
            >
                est. {{ generation.estimate.min.display }}–{{
                    generation.estimate.max.display
                }}
            </div>
        </template>
        <template v-else>
            <span class="text-muted-foreground">est. </span>
            <span class="font-medium"
                >{{ generation.estimate.min.display }}–{{
                    generation.estimate.max.display
                }}</span
            >
            <div class="text-xs text-muted-foreground">
                held until it finishes
            </div>
        </template>
    </div>
</template>
