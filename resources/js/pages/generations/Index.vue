<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ImageOff, Sparkles } from '@lucide/vue';
import { computed, watch } from 'vue';
import GenerationCost from '@/components/GenerationCost.vue';
import GenerationStatusBadge from '@/components/GenerationStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/generations';
import { create, index, show } from '@/routes/generations';
import type { Generation, Paginated } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: index() }] },
});

const props = defineProps<{
    generations: Paginated<Generation>;
    hasActive: boolean;
}>();

const currentPage = computed(() => props.generations.meta?.current_page ?? 1);

// Refresh while anything is in flight; stop once everything has settled.
const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'hasActive', 'credits'] },
    { autoStart: false },
);

watch(
    () => props.hasActive,
    (active) => (active ? start() : stop()),
    { immediate: true },
);
</script>

<template>
    <Head title="History" />

    <div class="mx-auto w-full max-w-6xl space-y-4 p-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="font-display text-3xl">History</h1>
                <p class="text-sm text-muted-foreground">
                    Prices show the estimate until a generation finishes, then
                    the exact charge.
                </p>
            </div>
            <Button as-child>
                <Link :href="create()"><Sparkles /> New</Link>
            </Button>
        </div>

        <div
            v-if="generations.data.length === 0"
            class="rounded-lg border border-dashed p-12 text-center text-sm text-muted-foreground"
        >
            No generations yet.
            <Link :href="create()" class="font-medium underline"
                >Create your first one</Link
            >.
        </div>

        <ul v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="generation in generations.data" :key="generation.id">
                <Link
                    :href="show(generation.id)"
                    class="group block overflow-hidden rounded-lg border transition-shadow hover:shadow-md"
                >
                    <div
                        class="flex aspect-square items-center justify-center bg-muted"
                    >
                        <img
                            v-if="generation.image_url"
                            :src="generation.image_url"
                            :alt="generation.prompt"
                            class="size-full object-cover"
                            loading="lazy"
                        />
                        <div
                            v-else
                            class="flex flex-col items-center gap-2 p-4 text-center text-xs text-muted-foreground"
                        >
                            <template v-if="generation.image_expired">
                                <ImageOff class="size-6" />
                                Image link expired (Pixelforge keeps images for
                                24h)
                            </template>
                            <template
                                v-else-if="generation.status === 'failed'"
                            >
                                <ImageOff class="size-6" />
                                {{
                                    generation.error_message ??
                                    'Generation failed'
                                }}
                            </template>
                            <GenerationStatusBadge
                                v-else
                                :status="generation.status"
                            />
                        </div>
                    </div>
                    <div class="space-y-2 p-3">
                        <p class="line-clamp-2 text-sm">
                            {{ generation.prompt }}
                        </p>
                        <div class="flex items-end justify-between gap-2">
                            <GenerationCost :generation="generation" />
                            <GenerationStatusBadge
                                :status="generation.status"
                            />
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ generation.size }} · {{ generation.quality }} ·
                            {{ formatDate(generation.created_at) }}
                        </p>
                    </div>
                </Link>
            </li>
        </ul>

        <nav
            v-if="(generations.meta?.last_page ?? 1) > 1"
            class="flex items-center justify-center gap-2 text-sm"
        >
            <Button v-if="currentPage > 1" variant="outline" size="sm" as-child>
                <Link :href="index({ query: { page: currentPage - 1 } })"
                    >Previous</Link
                >
            </Button>
            <span class="text-muted-foreground"
                >Page {{ currentPage }} of
                {{ generations.meta?.last_page }}</span
            >
            <Button
                v-if="currentPage < (generations.meta?.last_page ?? 1)"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="index({ query: { page: currentPage + 1 } })"
                    >Next</Link
                >
            </Button>
        </nav>
    </div>
</template>
