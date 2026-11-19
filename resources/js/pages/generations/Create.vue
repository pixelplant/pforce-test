<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ImagePlus, Info, Plus, Sparkles, X } from '@lucide/vue';
import { watchDebounced } from '@vueuse/core';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatTokens, tokenLabels } from '@/lib/generations';
import { cn } from '@/lib/utils';
import { index as creditsIndex } from '@/routes/credits';
import { create, estimate as estimateRoute, store } from '@/routes/generations';
import type { Estimate } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Generate', href: create() }] },
});

const props = defineProps<{
    options: {
        sizes: string[];
        qualities: string[];
        max_prompt: number;
        max_reference_images: number;
    };
}>();

const page = usePage();
const credits = computed(() => page.props.credits);

const form = useForm({
    prompt: '',
    size: props.options.sizes[0] ?? '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const sizeLabels: Record<string, { label: string; w: number; h: number }> = {
    '1024x1024': { label: 'Square', w: 16, h: 16 },
    '1536x1024': { label: 'Landscape', w: 20, h: 13 },
    '1024x1536': { label: 'Portrait', w: 13, h: 20 },
};

const qualityHints: Record<string, string> = {
    low: 'Fast drafts',
    medium: 'Balanced',
    high: 'Most detail',
};

// Code points, matching Pixelforge's (and our server's) Unicode character count.
const characters = computed(() => [...form.prompt].length);
const overLimit = computed(() => characters.value > props.options.max_prompt);
const referenceCount = computed(
    () => form.reference_images.filter((url) => url.trim() !== '').length,
);

const estimate = ref<Estimate | null>(null);
const estimating = ref(false);
const estimateError = ref<string | null>(null);

async function refreshEstimate(): Promise<void> {
    estimating.value = true;
    estimateError.value = null;

    try {
        const response = await fetch(
            estimateRoute.url({
                query: {
                    characters: characters.value,
                    size: form.size,
                    quality: form.quality,
                    reference_images: referenceCount.value,
                },
            }),
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error();
        }

        estimate.value = (await response.json()) as Estimate;
    } catch {
        estimateError.value = 'Could not load an estimate right now.';
    } finally {
        estimating.value = false;
    }
}

watchDebounced(
    [characters, () => form.size, () => form.quality, referenceCount],
    refreshEstimate,
    { debounce: 250, immediate: true },
);

const canAddReference = computed(
    () => form.reference_images.length < props.options.max_reference_images,
);

function addReference(): void {
    if (canAddReference.value) {
        form.reference_images.push('');
    }
}

function removeReference(i: number): void {
    form.reference_images.splice(i, 1);
}

const canSubmit = computed(
    () =>
        form.prompt.trim() !== '' &&
        !form.processing &&
        estimate.value?.affordable !== false,
);

// Server errors can be keyed by fields that aren't in the form (array items, credits).
function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

// Bound from script: a literal "//" in a template attribute confuses vue-tsc.
const referencePlaceholder = 'https://example.com/reference.png';

function referenceLabel(index: number): string {
    return `Reference image ${index + 1} URL`;
}

function referenceError(index: number): string | undefined {
    return fieldError(`reference_images.${index}`);
}

function submit(): void {
    form.post(store.url(), { preserveScroll: true });
}
</script>

<template>
    <Head title="Generate" />

    <div
        class="mx-auto grid w-full max-w-6xl gap-6 p-4 lg:grid-cols-[1fr_360px]"
    >
        <form class="space-y-6" @submit.prevent="submit">
            <div>
                <h1 class="font-display text-3xl">Generate an image</h1>
                <p class="text-sm text-muted-foreground">
                    You see the price range before submitting, and pay the exact
                    cost once the image is ready.
                </p>
            </div>

            <div class="grid gap-2">
                <div class="flex items-baseline justify-between">
                    <Label for="prompt">Prompt</Label>
                    <span
                        class="text-xs text-muted-foreground tabular-nums"
                        :class="{
                            'text-destructive': overLimit,
                        }"
                        >{{ characters.toLocaleString() }} /
                        {{ options.max_prompt.toLocaleString() }}</span
                    >
                </div>
                <textarea
                    id="prompt"
                    v-model="form.prompt"
                    rows="5"
                    :maxlength="options.max_prompt"
                    placeholder="A lighthouse on a cliff at dusk, oil painting"
                    class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                ></textarea>
                <InputError :message="form.errors.prompt" />
                <p class="text-xs text-muted-foreground">
                    Testing tip: add <code>[fail]</code>, <code>[slow]</code>,
                    <code>[duplicate]</code> or <code>[succeed]</code> to the
                    prompt.
                </p>
            </div>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Size</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="size in options.sizes"
                        :key="size"
                        :class="
                            cn(
                                'flex cursor-pointer flex-col items-center gap-2 rounded-lg border p-3 text-sm transition-colors has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                                form.size === size
                                    ? 'border-primary bg-accent'
                                    : 'hover:bg-accent/50',
                            )
                        "
                    >
                        <input
                            v-model="form.size"
                            type="radio"
                            name="size"
                            :value="size"
                            class="sr-only"
                        />
                        <span
                            class="rounded-sm border-2 border-current opacity-70"
                            :style="{
                                width: `${(sizeLabels[size]?.w ?? 16) * 1.5}px`,
                                height: `${(sizeLabels[size]?.h ?? 16) * 1.5}px`,
                            }"
                        />
                        <span class="font-medium">{{
                            sizeLabels[size]?.label ?? size
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            size
                        }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.size" />
            </fieldset>

            <fieldset class="grid gap-2">
                <legend class="mb-2 text-sm font-medium">Quality</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label
                        v-for="quality in options.qualities"
                        :key="quality"
                        :class="
                            cn(
                                'cursor-pointer rounded-lg border p-3 text-sm transition-colors has-focus-visible:ring-[3px] has-focus-visible:ring-ring/50',
                                form.quality === quality
                                    ? 'border-primary bg-accent'
                                    : 'hover:bg-accent/50',
                            )
                        "
                    >
                        <input
                            v-model="form.quality"
                            type="radio"
                            name="quality"
                            :value="quality"
                            class="sr-only"
                        />
                        <span class="block font-medium capitalize">{{
                            quality
                        }}</span>
                        <span class="text-xs text-muted-foreground">{{
                            qualityHints[quality]
                        }}</span>
                    </label>
                </div>
                <InputError :message="form.errors.quality" />
            </fieldset>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-medium"
                        >Reference images (optional)</span
                    >
                    <span class="text-xs text-muted-foreground"
                        >{{ form.reference_images.length }} /
                        {{ options.max_reference_images }}</span
                    >
                </div>
                <div
                    v-for="(_url, index) in form.reference_images"
                    :key="index"
                    class="grid gap-1"
                >
                    <div class="flex gap-2">
                        <Input
                            v-model="form.reference_images[index]"
                            type="url"
                            :placeholder="referencePlaceholder"
                            :aria-label="referenceLabel(index)"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label="Remove reference image"
                            @click="removeReference(index)"
                        >
                            <X />
                        </Button>
                    </div>
                    <InputError :message="referenceError(index)" />
                </div>
                <Button
                    v-if="canAddReference"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="w-fit"
                    @click="addReference"
                >
                    <ImagePlus /> Add reference image URL
                </Button>
                <p class="text-xs text-muted-foreground">
                    Each reference image adds 765 input tokens.
                </p>
                <InputError :message="form.errors.reference_images" />
            </div>

            <div class="lg:hidden">
                <InputError :message="fieldError('credits')" />
            </div>

            <Button type="submit" size="lg" :disabled="!canSubmit">
                <Spinner v-if="form.processing" />
                <Sparkles v-else />
                Generate
                <span v-if="estimate" class="tabular-nums opacity-80"
                    >· up to {{ estimate.max_charge.display }}</span
                >
            </Button>
        </form>

        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            <div class="rounded-lg border p-4">
                <div class="flex items-center justify-between">
                    <h2 class="eyebrow text-muted-foreground">
                        Estimated price
                    </h2>
                    <Spinner
                        v-if="estimating"
                        class="size-4 text-muted-foreground"
                    />
                </div>

                <p v-if="estimateError" class="mt-2 text-sm text-destructive">
                    {{ estimateError }}
                </p>

                <template v-else-if="estimate">
                    <p class="mt-2 font-display text-4xl tabular-nums">
                        {{ estimate.min_charge.display }}
                        <span class="text-muted-foreground">–</span>
                        {{ estimate.max_charge.display }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        Reasoning tokens and the exact prompt token count are
                        only known after generation, so we show a range. You pay
                        the actual cost. Failed generations are free.
                    </p>

                    <table class="mt-4 w-full text-xs">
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
                            </tr>
                        </thead>
                        <tbody class="tabular-nums">
                            <tr
                                v-for="line in estimate.lines"
                                :key="line.type"
                                class="border-t"
                            >
                                <td class="py-1">
                                    {{ tokenLabels[line.type] }}
                                </td>
                                <td class="py-1 text-right">
                                    <template
                                        v-if="
                                            line.min_tokens === line.max_tokens
                                        "
                                        >{{
                                            formatTokens(line.min_tokens)
                                        }}</template
                                    >
                                    <template v-else
                                        >{{ formatTokens(line.min_tokens) }}–{{
                                            formatTokens(line.max_tokens)
                                        }}</template
                                    >
                                </td>
                                <td class="py-1 text-right">
                                    {{ line.rate }}
                                </td>
                            </tr>
                            <tr class="border-t">
                                <td class="py-1" colspan="2">
                                    Pixelforge cost
                                </td>
                                <td class="py-1 text-right">
                                    {{ estimate.min_cost.display }}–{{
                                        estimate.max_cost.display
                                    }}
                                </td>
                            </tr>
                            <tr>
                                <td class="py-1" colspan="2">Service fee</td>
                                <td class="py-1 text-right">
                                    +{{ estimate.markup_percent }}%
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </div>

            <div v-if="credits" class="rounded-lg border p-4 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-muted-foreground">Available credit</span>
                    <span class="font-medium tabular-nums">{{
                        credits.available.display
                    }}</span>
                </div>
                <p
                    v-if="credits.available.nano !== credits.balance.nano"
                    class="mt-1 text-xs text-muted-foreground"
                >
                    Some credit is held for generations in progress.
                </p>
                <div
                    v-if="estimate && !estimate.affordable"
                    class="mt-3 flex items-start gap-2 rounded-md bg-amber-50 p-2 text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                >
                    <Info class="mt-0.5 size-4 shrink-0" />
                    <span
                        >We hold the maximum estimate while it generates, so you
                        need at least
                        {{ estimate.max_charge.display }} available.
                        <Link
                            :href="creditsIndex()"
                            class="font-medium underline"
                            >Buy credits</Link
                        ></span
                    >
                </div>
                <InputError
                    class="mt-2 hidden lg:block"
                    :message="fieldError('credits')"
                />
                <Link
                    v-if="estimate?.affordable !== false"
                    :href="creditsIndex()"
                    class="mt-2 inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                    ><Plus class="size-3" /> Add credits</Link
                >
            </div>
        </aside>
    </div>
</template>
