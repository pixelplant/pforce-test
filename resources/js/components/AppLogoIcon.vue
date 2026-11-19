<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- Pixel-grid mark: a 3×3 grid "forging" into a solid corner. -->
    <svg viewBox="0 0 24 24" :class="className" v-bind="$attrs">
        <g fill="currentColor">
            <rect x="2" y="2" width="5.5" height="5.5" rx="1" opacity="0.35" />
            <rect
                x="9.25"
                y="2"
                width="5.5"
                height="5.5"
                rx="1"
                opacity="0.6"
            />
            <rect x="16.5" y="2" width="5.5" height="5.5" rx="1" />
            <rect
                x="2"
                y="9.25"
                width="5.5"
                height="5.5"
                rx="1"
                opacity="0.6"
            />
            <rect x="9.25" y="9.25" width="5.5" height="5.5" rx="1" />
            <rect x="16.5" y="9.25" width="5.5" height="5.5" rx="1" />
            <rect x="2" y="16.5" width="5.5" height="5.5" rx="1" />
            <rect x="9.25" y="16.5" width="5.5" height="5.5" rx="1" />
            <rect x="16.5" y="16.5" width="5.5" height="5.5" rx="1" />
        </g>
    </svg>
</template>
