<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CircleAlert, CircleCheck } from '@lucide/vue';
import { reactive } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { report } from '@/routes/admin';
import type { Money } from '@/types';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Admin report', href: report() }] },
});

type Day = {
    date: string;
    generations: number;
    charge: Money;
    cost: Money;
    profit: Money;
    provider_cost: Money | null;
    difference: Money | null;
};

type UserRow = {
    id: number;
    name: string;
    email: string;
    generations: number;
    charge: Money;
    cost: Money;
    profit: Money;
    balance: Money;
};

const props = defineProps<{
    range: { from: string; to: string };
    days: Day[];
    users: UserRow[];
    totals: {
        generations: number;
        charge: Money;
        cost: Money;
        profit: Money;
        provider_cost: Money | null;
        difference: Money | null;
    };
    providerError: string | null;
    inFlight: { count: number; held: Money };
}>();

const filters = reactive({ ...props.range });

function apply(): void {
    router.get(report.url(), filters, { preserveScroll: true });
}
</script>

<template>
    <Head title="Admin report" />

    <div class="mx-auto w-full max-w-6xl space-y-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-3xl">Spend and profit</h1>
                <p class="text-sm text-muted-foreground">
                    Days are UTC and grouped by completion time, the same way
                    Pixelforge bills in <code>GET /v1/usage</code>.
                </p>
            </div>
            <form class="flex items-end gap-2" @submit.prevent="apply">
                <div class="grid gap-1">
                    <Label for="from" class="text-xs">From</Label>
                    <Input id="from" v-model="filters.from" type="date" />
                </div>
                <div class="grid gap-1">
                    <Label for="to" class="text-xs">To</Label>
                    <Input id="to" v-model="filters.to" type="date" />
                </div>
                <Button type="submit" variant="outline">Apply</Button>
            </form>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-lg border p-4">
                <p class="text-xs text-muted-foreground">Credits spent</p>
                <p class="font-display text-4xl tabular-nums">
                    {{ totals.charge.display }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ totals.generations }} billed generations
                </p>
            </div>
            <div class="rounded-lg border p-4">
                <p class="text-xs text-muted-foreground">Provider cost</p>
                <p class="font-display text-4xl tabular-nums">
                    {{ totals.cost.display }}
                </p>
                <p
                    v-if="totals.provider_cost"
                    class="text-xs text-muted-foreground"
                >
                    Pixelforge reports ${{ totals.provider_cost.usd }}
                </p>
            </div>
            <div class="rounded-lg border p-4">
                <p class="text-xs text-muted-foreground">Profit</p>
                <p class="font-display text-4xl tabular-nums">
                    {{ totals.profit.display }}
                </p>
            </div>
            <div class="rounded-lg border p-4">
                <p class="text-xs text-muted-foreground">In flight now</p>
                <p class="font-display text-4xl tabular-nums">
                    {{ inFlight.count }}
                </p>
                <p class="text-xs text-muted-foreground">
                    {{ inFlight.held.display }} held
                </p>
            </div>
        </div>

        <div
            v-if="providerError"
            class="flex items-center gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"
        >
            <CircleAlert class="size-4" /> {{ providerError }}
        </div>

        <section class="space-y-2">
            <h2 class="eyebrow text-muted-foreground">Daily</h2>
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm tabular-nums">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 text-left font-normal">
                                Date (UTC)
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Generations
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Credits spent
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Provider cost (ours)
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Pixelforge /usage
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="day in days"
                            :key="day.date"
                            class="border-t"
                            :class="{
                                'text-muted-foreground':
                                    day.generations === 0 &&
                                    !day.provider_cost?.nano,
                            }"
                        >
                            <td class="px-4 py-2">{{ day.date }}</td>
                            <td class="px-4 py-2 text-right">
                                {{ day.generations }}
                            </td>
                            <td
                                class="px-4 py-2 text-right"
                                :title="`$${day.charge.usd}`"
                            >
                                {{ day.charge.display }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                ${{ day.cost.usd }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                <span
                                    v-if="day.provider_cost"
                                    class="inline-flex items-center gap-1"
                                >
                                    ${{ day.provider_cost.usd }}
                                    <CircleCheck
                                        v-if="day.difference?.nano === 0"
                                        class="size-3.5 text-emerald-600"
                                        aria-label="Matches"
                                    />
                                    <span
                                        v-else
                                        class="text-xs text-amber-600"
                                        :title="`Our cost minus Pixelforge's: $${day.difference?.usd}`"
                                        >Δ {{ day.difference?.usd }}</span
                                    >
                                </span>
                                <span v-else>n/a</span>
                            </td>
                            <td
                                class="px-4 py-2 text-right"
                                :title="`$${day.profit.usd}`"
                            >
                                {{ day.profit.display }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-muted-foreground">
                A difference usually means a generation is still settling, or
                was made with this API key from another environment.
            </p>
        </section>

        <section class="space-y-2">
            <h2 class="eyebrow text-muted-foreground">Per user</h2>
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm tabular-nums">
                    <thead class="bg-muted/50 text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 text-left font-normal">
                                User
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Generations
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Credits spent
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Provider cost
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Profit
                            </th>
                            <th class="px-4 py-2 text-right font-normal">
                                Balance
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="user in users"
                            :key="user.id"
                            class="border-t"
                        >
                            <td class="px-4 py-2">
                                <div>{{ user.name }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ user.email }}
                                </div>
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ user.generations }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ user.charge.display }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ user.cost.display }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ user.profit.display }}
                            </td>
                            <td class="px-4 py-2 text-right">
                                {{ user.balance.display }}
                            </td>
                        </tr>
                        <tr v-if="users.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-6 text-center text-muted-foreground"
                            >
                                No billed generations in this range.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
