<script setup lang="ts">
import { statusLabels } from '@/lib/generations';
import { cn } from '@/lib/utils';
import type { GenerationStatus } from '@/types';

defineProps<{ status: GenerationStatus }>();

// Status tags: 4px radius, tracked mono, desaturated tints (style guide "Status Pill").
const styles: Record<GenerationStatus, string> = {
    pending: 'bg-muted text-muted-foreground',
    queued: 'bg-halo-violet/25 text-midnight-ink dark:bg-halo-violet/15 dark:text-halo-violet',
    processing:
        'bg-signal-blue/10 text-signal-blue dark:bg-signal-blue/30 dark:text-[#b7c3ff]',
    succeeded:
        'bg-emerald-700/10 text-emerald-800 dark:bg-emerald-400/10 dark:text-emerald-300',
    failed: 'bg-red-700/10 text-red-800 dark:bg-red-400/10 dark:text-red-300',
};

const dots: Record<GenerationStatus, string> = {
    pending: 'bg-current animate-pulse',
    queued: 'bg-current',
    processing: 'bg-current animate-pulse',
    succeeded: 'bg-current',
    failed: 'bg-current',
};
</script>

<template>
    <span
        :class="
            cn(
                'inline-flex items-center gap-1.5 rounded-sm px-2 py-1 data-label leading-none',
                styles[status],
            )
        "
    >
        <span :class="cn('size-1.5 rounded-full', dots[status])" />
        {{ statusLabels[status] }}
    </span>
</template>
