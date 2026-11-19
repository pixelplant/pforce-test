<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { CreditCard } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/generations';
import { index, store } from '@/routes/credits';
import { show } from '@/routes/generations';
import type { Money, Paginated } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Credits', href: index() }] },
});

type Entry = {
    id: number;
    type: 'signup_bonus' | 'top_up' | 'generation_charge';
    description: string;
    amount: Money;
    generation_id: string | null;
    created_at: string;
};

defineProps<{
    entries: Paginated<Entry>;
    held: Money;
    topUpOptions: Money[];
}>();

const page = usePage();
const credits = computed(() => page.props.credits);
const buying = ref<number | null>(null);

function buy(amount: Money): void {
    buying.value = amount.nano;
    router.post(
        store.url(),
        { amount_nano: amount.nano },
        { preserveScroll: true, onFinish: () => (buying.value = null) },
    );
}
</script>

<template>
    <Head title="Credits" />

    <div class="mx-auto w-full max-w-4xl space-y-6 p-4">
        <div>
            <h1 class="font-display text-3xl">Credits</h1>
            <p class="text-sm text-muted-foreground">
                Each generation holds its maximum estimate while it runs. When
                it finishes you're charged the exact cost and the rest is
                released.
            </p>
        </div>

        <div v-if="credits" class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-lg border p-4">
                <p class="data-label text-muted-foreground">Available</p>
                <p class="font-display text-4xl tabular-nums">
                    {{ credits.available.display }}
                </p>
            </div>
            <div class="rounded-lg border p-4">
                <p class="text-xs text-muted-foreground">
                    Held for in-progress generations
                </p>
                <p class="font-display text-4xl tabular-nums">
                    {{ held.display }}
                </p>
            </div>
            <div class="rounded-lg border p-4">
                <p class="text-xs text-muted-foreground">Balance</p>
                <p
                    class="font-display text-4xl tabular-nums"
                    :title="`Exact: $${credits.balance.usd}`"
                >
                    {{ credits.balance.display }}
                </p>
            </div>
        </div>

        <div class="rounded-lg border p-4">
            <h2 class="eyebrow text-muted-foreground">Buy credits</h2>
            <p class="mb-3 text-xs text-muted-foreground">
                Simulated purchase. No payment is taken.
            </p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="option in topUpOptions"
                    :key="option.nano"
                    variant="outline"
                    :disabled="buying !== null"
                    @click="buy(option)"
                >
                    <CreditCard />
                    {{ option.display.replace(/\.?0+$/, '') }}
                </Button>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-xs text-muted-foreground">
                    <tr>
                        <th class="px-4 py-2 text-left font-normal">Date</th>
                        <th class="px-4 py-2 text-left font-normal">
                            Description
                        </th>
                        <th class="px-4 py-2 text-right font-normal">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="entry in entries.data"
                        :key="entry.id"
                        class="border-t"
                    >
                        <td
                            class="px-4 py-2 whitespace-nowrap text-muted-foreground"
                        >
                            {{ formatDate(entry.created_at) }}
                        </td>
                        <td class="px-4 py-2">
                            <Link
                                v-if="entry.generation_id"
                                :href="show(entry.generation_id)"
                                class="hover:underline"
                                >{{ entry.description }}</Link
                            >
                            <span v-else>{{ entry.description }}</span>
                        </td>
                        <td
                            class="px-4 py-2 text-right tabular-nums"
                            :class="
                                entry.amount.nano > 0
                                    ? 'text-emerald-700 dark:text-emerald-400'
                                    : ''
                            "
                            :title="`Exact: $${entry.amount.usd}`"
                        >
                            {{ entry.amount.nano > 0 ? '+' : ''
                            }}{{ entry.amount.display }}
                        </td>
                    </tr>
                    <tr v-if="entries.data.length === 0">
                        <td
                            colspan="3"
                            class="px-4 py-6 text-center text-muted-foreground"
                        >
                            No transactions yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="entries.prev_page_url || entries.next_page_url"
            class="flex justify-center gap-2"
        >
            <Button
                v-if="entries.prev_page_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="entries.prev_page_url" preserve-scroll
                    >Previous</Link
                >
            </Button>
            <Button
                v-if="entries.next_page_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="entries.next_page_url" preserve-scroll>Next</Link>
            </Button>
        </div>
    </div>
</template>
