<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, ExternalLink, ImageOff } from '@lucide/vue';
import { computed, watch } from 'vue';
import GenerationStatusBadge from '@/components/GenerationStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    formatDate,
    formatTokens,
    isActive,
    retryReason,
    tokenLabels,
} from '@/lib/generations';
import { create, index } from '@/routes/generations';
import type { Breakdown, Generation, GenerationStatus } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: index() }] },
});

const props = defineProps<{
    generation: Generation;
    breakdown: Breakdown | null;
}>();

const active = computed(() => isActive(props.generation.status));

const { start, stop } = usePoll(
    2000,
    { only: ['generation', 'breakdown', 'credits'] },
    { autoStart: false },
);

watch(active, (value) => (value ? start() : stop()), { immediate: true });

const steps: { status: GenerationStatus; label: string }[] = [
    { status: 'pending', label: 'Submitted' },
    { status: 'queued', label: 'Queued' },
    { status: 'processing', label: 'Processing' },
    { status: 'succeeded', label: 'Done' },
];

const rank: Record<GenerationStatus, number> = {
    pending: 0,
    queued: 1,
    processing: 2,
    succeeded: 3,
    failed: 3,
};

const waitingReason = computed(() =>
    props.generation.status === 'pending'
        ? retryReason(props.generation.error_code)
        : null,
);
</script>

<template>
    <Head title="Generation" />

    <div class="mx-auto w-full max-w-6xl space-y-4 p-4">
        <div class="flex items-center justify-between gap-2">
            <Button variant="ghost" size="sm" as-child>
                <Link :href="index()"><ArrowLeft /> History</Link>
            </Button>
            <Button variant="outline" size="sm" as-child>
                <Link :href="create()">New generation</Link>
            </Button>
        </div>

        <div class="grid gap-6 lg:grid-cols-[1fr_380px]">
            <div
                class="flex min-h-80 items-center justify-center overflow-hidden rounded-lg border bg-muted"
            >
                <a
                    v-if="generation.image_url"
                    :href="generation.image_url"
                    target="_blank"
                    rel="noopener"
                    class="block"
                >
                    <img
                        :src="generation.image_url"
                        :alt="generation.prompt"
                        class="max-h-[75vh] w-auto"
                    />
                </a>
                <div
                    v-else
                    class="flex max-w-sm flex-col items-center gap-3 p-8 text-center text-sm text-muted-foreground"
                >
                    <template v-if="generation.image_expired">
                        <ImageOff class="size-8" />
                        The image link expired 24 hours after completion.
                        Pixelforge doesn't keep images longer.
                    </template>
                    <template v-else-if="generation.status === 'failed'">
                        <ImageOff class="size-8" />
                        <span class="font-medium text-foreground"
                            >No image was produced</span
                        >
                        {{ generation.error_message }}
                    </template>
                    <template v-else>
                        <Spinner class="size-8" />
                        <span>{{
                            waitingReason ??
                            (generation.status === 'processing'
                                ? 'Generating your image, usually 5 to 30 seconds…'
                                : 'Waiting in the queue…')
                        }}</span>
                    </template>
                </div>
            </div>

            <div class="space-y-4">
                <div class="space-y-3 rounded-lg border p-4">
                    <div class="flex items-center justify-between">
                        <GenerationStatusBadge :status="generation.status" />
                        <span class="text-xs text-muted-foreground">{{
                            formatDate(generation.created_at)
                        }}</span>
                    </div>

                    <ol
                        v-if="generation.status !== 'failed'"
                        class="flex items-center gap-1 text-xs"
                    >
                        <li
                            v-for="step in steps"
                            :key="step.status"
                            class="flex-1"
                        >
                            <div
                                class="mb-1 h-1 rounded-full"
                                :class="
                                    rank[generation.status] >= rank[step.status]
                                        ? 'bg-primary'
                                        : 'bg-muted'
                                "
                            />
                            <span
                                :class="
                                    rank[generation.status] >= rank[step.status]
                                        ? ''
                                        : 'text-muted-foreground'
                                "
                                >{{ step.label }}</span
                            >
                        </li>
                    </ol>

                    <p class="text-sm whitespace-pre-wrap">
                        {{ generation.prompt }}
                    </p>
                    <dl class="grid grid-cols-2 gap-y-1 text-xs">
                        <dt class="text-muted-foreground">Size</dt>
                        <dd>{{ generation.size }}</dd>
                        <dt class="text-muted-foreground">Quality</dt>
                        <dd class="capitalize">{{ generation.quality }}</dd>
                        <dt class="text-muted-foreground">Reference images</dt>
                        <dd>{{ generation.reference_images.length }}</dd>
                        <template v-if="generation.provider_id">
                            <dt class="text-muted-foreground">Pixelforge ID</dt>
                            <dd class="font-mono break-all">
                                {{ generation.provider_id }}
                            </dd>
                        </template>
                        <template v-if="generation.image_url_expires_at">
                            <dt class="text-muted-foreground">Image expires</dt>
                            <dd>
                                {{
                                    formatDate(generation.image_url_expires_at)
                                }}
                            </dd>
                        </template>
                    </dl>
                    <ul
                        v-if="generation.reference_images.length"
                        class="space-y-1 text-xs"
                    >
                        <li
                            v-for="url in generation.reference_images"
                            :key="url"
                            class="truncate"
                        >
                            <a
                                :href="url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                                ><ExternalLink class="size-3" /> {{ url }}</a
                            >
                        </li>
                    </ul>
                </div>

                <div class="space-y-3 rounded-lg border p-4 text-sm">
                    <h2 class="eyebrow text-muted-foreground">Cost</h2>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">Estimated</span>
                        <span class="tabular-nums"
                            >{{ generation.estimate.min.display }}–{{
                                generation.estimate.max.display
                            }}</span
                        >
                    </div>
                    <div class="flex justify-between">
                        <span class="text-muted-foreground">Charged</span>
                        <span
                            v-if="generation.charge"
                            class="font-semibold tabular-nums"
                            :title="`Exact: $${generation.charge.usd}`"
                            >{{ generation.charge.display }}</span
                        >
                        <span v-else class="text-muted-foreground"
                            >pending, up to
                            {{ generation.estimate.max.display }} held</span
                        >
                    </div>
                    <p
                        v-if="generation.status === 'failed'"
                        class="text-xs text-muted-foreground"
                    >
                        Failed generations are never charged. The held credit
                        was released.
                    </p>

                    <table v-if="breakdown" class="w-full text-xs tabular-nums">
                        <thead class="text-muted-foreground">
                            <tr>
                                <th class="pb-1 text-left font-normal">
                                    Tokens
                                </th>
                                <th class="pb-1 text-right font-normal">
                                    Count
                                </th>
                                <th class="pb-1 text-right font-normal">
                                    $/1M
                                </th>
                                <th class="pb-1 text-right font-normal">
                                    Cost
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in breakdown.lines"
                                :key="line.type"
                                class="border-t"
                            >
                                <td class="py-1">
                                    {{ tokenLabels[line.type] }}
                                </td>
                                <td class="py-1 text-right">
                                    {{ formatTokens(line.tokens) }}
                                </td>
                                <td class="py-1 text-right">{{ line.rate }}</td>
                                <td class="py-1 text-right">
                                    ${{ line.cost }}
                                </td>
                            </tr>
                            <tr class="border-t">
                                <td class="py-1" colspan="3">
                                    Pixelforge cost
                                </td>
                                <td class="py-1 text-right">
                                    ${{ breakdown.provider_cost }}
                                </td>
                            </tr>
                            <tr>
                                <td class="py-1" colspan="3">
                                    + {{ breakdown.markup_percent }}% service
                                    fee
                                </td>
                                <td class="py-1 text-right font-semibold">
                                    ${{ breakdown.charge }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>
