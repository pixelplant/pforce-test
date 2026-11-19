<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    Coins,
    History,
    LayoutGrid,
    ShieldCheck,
    Sparkles,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import { home, login, register } from '@/routes';
import { create } from '@/routes/generations';
import type { Money } from '@/types';

const props = defineProps<{
    markupPercent: number;
    signupCredit: Money;
}>();

// --- Example numbers: a real generation made with this app (low, 1024x1024). ---
// Integer nano-USD throughout, the same way the server bills.
const exampleLines = [
    { label: 'Prompt text', tokens: 8, rate: '5.00', costNano: 40_000 },
    { label: 'Output image', tokens: 280, rate: '40.00', costNano: 11_200_000 },
    { label: 'Reasoning', tokens: 354, rate: '12.50', costNano: 4_425_000 },
];
const exampleCostNano = exampleLines.reduce((sum, l) => sum + l.costNano, 0);
const exampleMinNano = 14_031_250;
const exampleMaxNano = 21_868_750;
const exampleChargeNano = computed(() =>
    Math.ceil((exampleCostNano * (100 + props.markupPercent)) / 100),
);

// Display only; the amounts above are exact integers.
function usd(nano: number, decimals = 4): string {
    return `$${(nano / 1_000_000_000).toFixed(decimals)}`;
}

const freeCredit = computed(() => usd(props.signupCredit.nano, 2));
const page = usePage();
const isSignedIn = computed(() => Boolean(page.props.auth.user));

// --- Hero particle sphere: a Fibonacci sphere projected flat. Points crowd toward ---
// the rim, giving the dense-edge, hollow-centre vignette from the style guide.
type Particle = { x: number; y: number; r: number; o: number };

const particles: Particle[] = (() => {
    const count = 1400;
    const radius = 300;
    const golden = Math.PI * (3 - Math.sqrt(5));
    const points: Particle[] = [];

    for (let i = 0; i < count; i++) {
        const y = 1 - (i / (count - 1)) * 2;
        const ring = Math.sqrt(1 - y * y);
        const theta = golden * i;
        const x = Math.cos(theta) * ring;
        const z = Math.sin(theta) * ring;
        const depth = (z + 1) / 2; // 0 = back, 1 = front
        // Fade toward the centre so the headline sits in a clear void.
        const fromCentre = Math.hypot(x, y);
        const edge = Math.min(1, Math.max(0, (fromCentre - 0.55) / 0.35));

        if (edge === 0) {
            continue;
        }

        points.push({
            x: Math.round(x * radius * 100) / 100,
            y: Math.round(y * radius * 100) / 100,
            r: 0.6 + depth * 1.1,
            o: (0.15 + depth * 0.7) * edge,
        });
    }

    return points;
})();

const steps = [
    {
        title: 'Describe it',
        body: 'Write a prompt, choose a size and quality, and optionally add up to four reference image URLs.',
    },
    {
        title: 'See the price first',
        body: 'A live estimate shows the lowest and highest possible price, token by token, before you commit.',
    },
    {
        title: 'Watch it generate',
        body: 'Queued, processing, done. Live status, usually in 5 to 30 seconds.',
    },
    {
        title: 'Pay the exact cost',
        body: 'When it succeeds you pay the real cost. If it fails, you pay nothing.',
    },
];

const features = [
    {
        icon: Coins,
        title: 'Transparent pricing',
        body: 'Every charge shows the tokens used, the rate for each and the service fee.',
    },
    {
        icon: ShieldCheck,
        title: 'Never charged twice',
        body: 'Retries, duplicate notifications and network hiccups are absorbed. Each image is billed once.',
    },
    {
        icon: History,
        title: 'Full history',
        body: 'Every generation with its status, estimate, final charge and image.',
    },
    {
        icon: Wallet,
        title: 'Credits you control',
        body: 'Credit is held only while an image generates, then the unused part is released.',
    },
];

const events = [
    {
        time: '00:00.0',
        text: 'Submitted. Up to $0.0219 held from credit',
        accent: false,
    },
    {
        time: '00:00.4',
        text: 'Accepted by the provider, queued',
        accent: false,
    },
    { time: '00:03.1', text: 'Processing started', accent: false },
    {
        time: '00:14.8',
        text: 'Succeeded. Charged $0.0196, rest released',
        accent: true,
    },
    { time: '00:14.9', text: 'Duplicate notification ignored', accent: false },
];

const keywords = [
    { word: '[succeed]', effect: 'Never fails randomly', tone: 'ok' },
    { word: '[fail]', effect: 'Accepted, then fails. Free', tone: 'bad' },
    { word: '[slow]', effect: 'Takes 60 to 90 seconds', tone: 'neutral' },
    {
        word: '[duplicate]',
        effect: 'Every webhook sent twice',
        tone: 'neutral',
    },
    { word: '[blocked]', effect: 'Rejected at submission', tone: 'bad' },
    { word: '[overloaded]', effect: 'Provider busy, retried', tone: 'neutral' },
] as const;

const toneClass = {
    ok: 'bg-emerald-400/10 text-emerald-300',
    bad: 'bg-red-400/10 text-red-300',
    neutral: 'bg-halo-violet/10 text-halo-violet',
} as const;
</script>

<template>
    <Head title="Pay-per-image generation" />

    <div class="min-h-screen bg-midnight-ink font-sans text-paper">
        <!-- Top navigation: floats over the hero -->
        <header class="absolute inset-x-0 top-0 z-20">
            <div
                class="mx-auto flex max-w-[1200px] items-center justify-between px-4 py-5 sm:px-6"
            >
                <Link
                    :href="home()"
                    class="font-display text-xl tracking-tight text-paper"
                >
                    {{ $page.props.name }}
                </Link>
                <nav class="hidden items-center md:flex" aria-label="Sections">
                    <a
                        v-for="link in [
                            { href: '#how', label: 'How it works' },
                            { href: '#pricing', label: 'Pricing' },
                            { href: '#edge-cases', label: 'Edge cases' },
                        ]"
                        :key="link.href"
                        :href="link.href"
                        class="px-5 py-2 eyebrow text-fog transition-colors hover:text-paper"
                        >{{ link.label }}</a
                    >
                </nav>
                <div class="flex items-center gap-2">
                    <template v-if="isSignedIn">
                        <Link
                            :href="create()"
                            class="inline-flex items-center gap-2 rounded-lg bg-signal-blue px-5 py-2.5 text-sm text-paper transition-colors hover:bg-signal-blue/90"
                        >
                            Open studio <ArrowRight class="size-4" />
                        </Link>
                    </template>
                    <template v-else>
                        <Link
                            :href="login()"
                            class="px-4 py-2 eyebrow text-paper"
                            >Sign in</Link
                        >
                        <Link
                            :href="register()"
                            class="rounded-lg bg-signal-blue px-5 py-2.5 text-sm text-paper transition-colors hover:bg-signal-blue/90"
                        >
                            Get started
                        </Link>
                    </template>
                </div>
            </div>
        </header>

        <main>
            <!-- Hero -->
            <section
                class="relative isolate flex min-h-[760px] items-center overflow-hidden pt-24 pb-16"
            >
                <div
                    class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_center,#06105a_0%,#00052e_62%)]"
                    aria-hidden="true"
                />
                <div
                    class="absolute top-1/2 left-1/2 -z-10 size-[680px] max-w-[160vw] -translate-x-1/2 -translate-y-1/2"
                    aria-hidden="true"
                >
                    <svg
                        class="size-full opacity-90 motion-safe:animate-[spin_180s_linear_infinite]"
                        viewBox="-340 -340 680 680"
                    >
                        <defs>
                            <radialGradient id="halo">
                                <stop
                                    offset="55%"
                                    stop-color="#34fcff"
                                    stop-opacity="0"
                                />
                                <stop
                                    offset="80%"
                                    stop-color="#34fcff"
                                    stop-opacity="0.08"
                                />
                                <stop
                                    offset="100%"
                                    stop-color="#34fcff"
                                    stop-opacity="0"
                                />
                            </radialGradient>
                        </defs>
                        <circle r="340" fill="url(#halo)" />
                        <circle
                            v-for="(p, i) in particles"
                            :key="i"
                            :cx="p.x"
                            :cy="p.y"
                            :r="p.r"
                            :fill-opacity="p.o"
                            fill="#34fcff"
                        />
                    </svg>
                </div>

                <!-- Floating system cards -->
                <div
                    class="pointer-events-none absolute inset-0 mx-auto hidden max-w-[1200px] lg:block"
                    aria-hidden="true"
                >
                    <div
                        class="absolute top-40 left-6 w-64 rounded-lg border border-fog/60 bg-midnight-ink p-5"
                    >
                        <div class="mb-2 flex items-center gap-2">
                            <span
                                class="size-2 rounded-full bg-arc-cyan shadow-[0_0_10px_#34fcff]"
                            />
                            <span class="data-label text-fog"
                                >generation.succeeded</span
                            >
                        </div>
                        <p class="text-sm text-paper">
                            Charged {{ usd(exampleChargeNano) }}. Rest of the
                            hold released.
                        </p>
                    </div>
                    <div
                        class="absolute top-[22rem] right-6 w-64 rounded-lg border border-slate-body bg-midnight-ink p-5"
                    >
                        <div class="mb-2 flex items-center gap-2">
                            <span class="size-2 rounded-full bg-halo-violet" />
                            <span class="data-label text-fog"
                                >Estimate · low · 1024²</span
                            >
                        </div>
                        <p class="text-sm text-paper">
                            {{ usd(exampleMinNano) }} –
                            {{ usd(exampleMaxNano) }}
                        </p>
                    </div>
                    <div
                        class="absolute bottom-20 left-24 w-60 rounded-lg border border-slate-body bg-midnight-ink p-5"
                    >
                        <div class="mb-2 flex items-center gap-2">
                            <span class="size-2 rounded-full bg-halo-violet" />
                            <span class="data-label text-fog"
                                >Webhook · evt_…9f2</span
                            >
                        </div>
                        <p class="text-sm text-paper">
                            Duplicate delivery ignored.
                        </p>
                    </div>
                </div>

                <div
                    class="relative mx-auto max-w-3xl px-4 text-center sm:px-6"
                >
                    <p class="mb-5 eyebrow text-halo-violet">
                        Image generation · billed by the token
                    </p>
                    <h1
                        class="font-display text-[40px] leading-[1.2] text-balance sm:text-[59px] sm:leading-[1.26]"
                    >
                        Generate images. Pay exactly what they cost.
                    </h1>
                    <p
                        class="mx-auto mt-6 max-w-xl text-lg leading-[1.57] text-halo-violet/80"
                    >
                        See a price range before you submit, watch the image
                        generate live, and get charged the real cost, to the
                        fraction of a cent. Failed generations are always free.
                    </p>
                    <div
                        class="mt-10 flex flex-wrap items-center justify-center gap-4"
                    >
                        <Link
                            :href="isSignedIn ? create() : register()"
                            class="inline-flex items-center gap-2 rounded-lg bg-signal-blue px-6 py-3.5 text-sm text-paper transition-colors hover:bg-signal-blue/90"
                        >
                            <Sparkles class="size-4" />
                            {{
                                isSignedIn
                                    ? 'Generate an image'
                                    : 'Create a free account'
                            }}
                        </Link>
                        <span v-if="!isSignedIn" class="data-label text-fog"
                            >{{ freeCredit }} free credit included</span
                        >
                    </div>
                </div>
            </section>

            <!-- Dark → light transition -->
            <div
                class="h-40 bg-linear-to-b from-midnight-ink via-[#3a2a7a] to-paper"
                aria-hidden="true"
            />

            <!-- Product showcase (light) -->
            <section class="bg-paper text-midnight-ink">
                <div class="mx-auto max-w-[1200px] px-4 pb-20 sm:px-6">
                    <p class="eyebrow text-signal-blue">The studio</p>
                    <h2
                        class="mt-3 max-w-[700px] font-display text-[32px] leading-[1.3] sm:text-[40px]"
                    >
                        The price is on screen before, during and after every
                        image.
                    </h2>

                    <!-- Browser chrome mockup -->
                    <div
                        class="mt-12 overflow-hidden rounded-lg border border-silver-border"
                        aria-label="Illustration of the studio"
                    >
                        <div
                            class="flex items-center gap-3 bg-[#2a2a2a] px-4 py-2.5"
                        >
                            <span class="flex gap-1.5" aria-hidden="true">
                                <span
                                    class="size-2.5 rounded-full bg-[#ff5f57]"
                                />
                                <span
                                    class="size-2.5 rounded-full bg-[#febc2e]"
                                />
                                <span
                                    class="size-2.5 rounded-full bg-[#28c840]"
                                />
                            </span>
                            <span
                                class="rounded-sm bg-black/30 px-3 py-1 data-label text-mist normal-case"
                                >{{ $page.props.name }} / generations /
                                gen_01M7…NGP8</span
                            >
                        </div>
                        <div class="flex bg-paper">
                            <div
                                class="hidden w-12 flex-col items-center gap-5 border-r border-silver-border py-5 text-slate-body sm:flex"
                                aria-hidden="true"
                            >
                                <Sparkles class="size-4" />
                                <History class="size-4 text-signal-blue" />
                                <Wallet class="size-4" />
                                <LayoutGrid class="size-4" />
                            </div>
                            <div
                                class="grid flex-1 gap-0 lg:grid-cols-[1fr_300px]"
                            >
                                <div class="p-6 sm:p-8">
                                    <div class="flex items-center gap-3">
                                        <span
                                            class="inline-flex items-center gap-1.5 rounded-sm bg-emerald-700/10 px-2 py-1 data-label leading-none text-emerald-800"
                                            ><span
                                                class="size-1.5 rounded-full bg-current"
                                            />Succeeded</span
                                        >
                                        <span class="text-sm text-slate-body"
                                            >"A red fox in snow" · low ·
                                            1024×1024</span
                                        >
                                    </div>

                                    <dl
                                        class="mt-8 grid grid-cols-1 gap-6 sm:grid-cols-3"
                                    >
                                        <div>
                                            <dt class="text-sm text-slate-body">
                                                Estimated
                                            </dt>
                                            <dd
                                                class="mt-1 font-display text-[26px] whitespace-nowrap tabular-nums sm:text-[28px]"
                                            >
                                                {{ usd(exampleMinNano) }}–{{
                                                    usd(exampleMaxNano).slice(1)
                                                }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-slate-body">
                                                Provider cost
                                            </dt>
                                            <dd
                                                class="mt-1 font-display text-[40px] tabular-nums"
                                            >
                                                {{ usd(exampleCostNano) }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-slate-body">
                                                You paid
                                            </dt>
                                            <dd
                                                class="mt-1 font-display text-[40px] text-signal-blue tabular-nums"
                                            >
                                                {{ usd(exampleChargeNano) }}
                                            </dd>
                                        </div>
                                    </dl>

                                    <!-- Lifecycle timeline -->
                                    <div class="mt-10" aria-hidden="true">
                                        <div class="space-y-2">
                                            <div
                                                class="flex items-center gap-3"
                                            >
                                                <span
                                                    class="w-20 data-label text-fog"
                                                    >Queued</span
                                                >
                                                <div
                                                    class="h-2 flex-1 rounded-sm bg-[#f3f4f8]"
                                                >
                                                    <div
                                                        class="ml-[2%] h-2 w-[18%] rounded-sm bg-halo-violet"
                                                    />
                                                </div>
                                            </div>
                                            <div
                                                class="flex items-center gap-3"
                                            >
                                                <span
                                                    class="w-20 data-label text-fog"
                                                    >Processing</span
                                                >
                                                <div
                                                    class="h-2 flex-1 rounded-sm bg-[#f3f4f8]"
                                                >
                                                    <div
                                                        class="ml-[20%] h-2 w-[78%] rounded-sm bg-signal-blue"
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                        <div
                                            class="mt-2 ml-[92px] flex justify-between data-label text-mist normal-case"
                                        >
                                            <span>0s</span><span>5s</span
                                            ><span>10s</span><span>15s</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Cost breakdown -->
                                <div
                                    class="border-t border-silver-border p-6 lg:border-t-0 lg:border-l"
                                >
                                    <p class="data-label text-fog">
                                        Cost breakdown
                                    </p>
                                    <table
                                        class="mt-4 w-full text-sm tabular-nums"
                                    >
                                        <tbody>
                                            <tr
                                                v-for="line in exampleLines"
                                                :key="line.label"
                                                class="border-b border-silver-border"
                                            >
                                                <td
                                                    class="py-2 text-slate-body"
                                                >
                                                    {{ line.label }}
                                                    <span
                                                        class="block font-mono text-[11px] text-mist"
                                                        >{{ line.tokens }} × ${{
                                                            line.rate
                                                        }}/1M</span
                                                    >
                                                </td>
                                                <td class="py-2 text-right">
                                                    {{ usd(line.costNano, 6) }}
                                                </td>
                                            </tr>
                                            <tr
                                                class="border-b border-silver-border"
                                            >
                                                <td
                                                    class="py-2 text-slate-body"
                                                >
                                                    + {{ markupPercent }}% fee
                                                </td>
                                                <td class="py-2 text-right">
                                                    {{
                                                        usd(
                                                            exampleChargeNano -
                                                                exampleCostNano,
                                                            6,
                                                        )
                                                    }}
                                                </td>
                                            </tr>
                                            <tr>
                                                <td class="pt-3 font-medium">
                                                    Total
                                                </td>
                                                <td
                                                    class="pt-3 text-right font-medium"
                                                >
                                                    {{
                                                        usd(
                                                            exampleChargeNano,
                                                            9,
                                                        )
                                                    }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- How it works (light, left-aligned) -->
            <section
                id="how"
                class="scroll-mt-8 border-t border-silver-border bg-paper text-midnight-ink"
            >
                <div class="mx-auto max-w-[1200px] px-4 py-20 sm:px-6">
                    <p class="eyebrow text-signal-blue">How it works</p>
                    <h2
                        class="mt-3 max-w-[700px] font-display text-[32px] leading-[1.3] sm:text-[40px]"
                    >
                        Four steps, with the price visible the whole way.
                    </h2>
                    <ol class="mt-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
                        <li v-for="(step, i) in steps" :key="step.title">
                            <span class="data-label text-signal-blue">{{
                                String(i + 1).padStart(2, '0')
                            }}</span>
                            <h3 class="mt-3 text-lg">{{ step.title }}</h3>
                            <p
                                class="mt-2 text-base leading-[1.54] text-slate-body"
                            >
                                {{ step.body }}
                            </p>
                        </li>
                    </ol>
                </div>
            </section>

            <!-- Pricing (light) -->
            <section
                id="pricing"
                class="scroll-mt-8 border-t border-silver-border bg-paper text-midnight-ink"
            >
                <div
                    class="mx-auto grid max-w-[1200px] gap-12 px-4 py-20 sm:px-6 lg:grid-cols-2"
                >
                    <div>
                        <p class="eyebrow text-signal-blue">Pricing</p>
                        <h2
                            class="mt-3 font-display text-[32px] leading-[1.3] sm:text-[40px]"
                        >
                            Why the price is a range
                        </h2>
                        <p
                            class="mt-4 max-w-md text-lg leading-[1.57] text-slate-body"
                        >
                            Images are priced in tokens. Some are known up
                            front. Others only once the image is finished.
                        </p>
                    </div>
                    <dl
                        class="divide-y divide-silver-border border-y border-silver-border"
                    >
                        <div class="py-5">
                            <dt class="data-label text-fog">
                                Known before you submit
                            </dt>
                            <dd class="mt-2 text-base text-slate-body">
                                The output image, set by size and quality, and
                                each reference image (765 tokens).
                            </dd>
                        </div>
                        <div class="py-5">
                            <dt class="data-label text-fog">
                                Known only afterwards
                            </dt>
                            <dd class="mt-2 text-base text-slate-body">
                                The exact prompt token count (within ±15% of the
                                estimate) and the reasoning tokens, which vary
                                with quality.
                            </dd>
                        </div>
                        <div class="py-5">
                            <dt class="data-label text-fog">
                                What you're charged
                            </dt>
                            <dd class="mt-2 text-base text-slate-body">
                                The provider's actual cost plus a
                                {{ markupPercent }}% service fee. The top of the
                                range is held while the image generates. The
                                difference comes back when it finishes.
                            </dd>
                        </div>
                    </dl>
                </div>
            </section>

            <!-- Reliability (dark) -->
            <section class="bg-midnight-ink">
                <div
                    class="mx-auto grid max-w-[1200px] gap-12 px-4 py-20 sm:px-6 lg:grid-cols-[1fr_420px]"
                >
                    <div>
                        <p class="eyebrow text-halo-violet">
                            Built for correctness
                        </p>
                        <h2
                            class="mt-3 max-w-[600px] font-display text-[32px] leading-[1.3] sm:text-[40px]"
                        >
                            Charged once, at the exact cost. Never for a
                            failure.
                        </h2>
                        <div class="mt-12 grid gap-8 sm:grid-cols-2">
                            <div
                                v-for="feature in features"
                                :key="feature.title"
                            >
                                <component
                                    :is="feature.icon"
                                    class="size-5 text-fog"
                                />
                                <h3 class="mt-3 text-base">
                                    {{ feature.title }}
                                </h3>
                                <p
                                    class="mt-1 text-sm leading-[1.57] text-mist"
                                >
                                    {{ feature.body }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Event summary panel -->
                    <div
                        class="self-start rounded-lg border border-slate-body bg-midnight-ink p-5"
                        aria-label="Example event log for one generation"
                    >
                        <p class="data-label text-fog">Event summary</p>
                        <ol class="mt-5 space-y-[15px]">
                            <li
                                v-for="event in events"
                                :key="event.time"
                                class="flex items-start gap-3"
                            >
                                <span
                                    class="mt-1.5 size-2 shrink-0 rotate-45"
                                    :class="
                                        event.accent
                                            ? 'bg-arc-cyan shadow-[0_0_8px_#34fcff]'
                                            : 'bg-signal-blue'
                                    "
                                    aria-hidden="true"
                                />
                                <span
                                    class="w-16 shrink-0 pt-px data-label text-fog normal-case"
                                    >{{ event.time }}</span
                                >
                                <span class="text-sm text-paper">{{
                                    event.text
                                }}</span>
                            </li>
                        </ol>
                    </div>
                </div>
            </section>

            <!-- Edge cases (dark) -->
            <section
                id="edge-cases"
                class="scroll-mt-8 border-t border-[#1b2050] bg-midnight-ink"
            >
                <div class="mx-auto max-w-[1200px] px-4 py-20 sm:px-6">
                    <p class="eyebrow text-halo-violet">Try the edge cases</p>
                    <h2
                        class="mt-3 max-w-[700px] font-display text-[32px] leading-[1.3] sm:text-[40px]"
                    >
                        Break it on purpose.
                    </h2>
                    <p class="mt-4 max-w-xl text-lg leading-[1.57] text-mist">
                        The image provider is a simulation. Add a keyword to any
                        prompt to see how failures, delays and duplicate events
                        are handled.
                    </p>
                    <ul class="mt-10 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li
                            v-for="k in keywords"
                            :key="k.word"
                            class="flex items-center justify-between gap-3 rounded-lg border border-slate-body p-4"
                        >
                            <code class="font-mono text-sm text-paper">{{
                                k.word
                            }}</code>
                            <span
                                class="rounded-sm px-2 py-1 data-label leading-none"
                                :class="toneClass[k.tone]"
                                >{{ k.effect }}</span
                            >
                        </li>
                    </ul>
                </div>
            </section>

            <!-- CTA -->
            <section
                class="relative isolate overflow-hidden border-t border-[#1b2050] bg-midnight-ink"
            >
                <div
                    class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_bottom,#06105a_0%,#00052e_60%)]"
                    aria-hidden="true"
                />
                <div
                    class="mx-auto max-w-[1200px] px-4 py-24 text-center sm:px-6"
                >
                    <h2
                        class="font-display text-[35px] leading-[1.3] sm:text-[54px]"
                    >
                        Ready to make something?
                    </h2>
                    <p class="mt-4 text-lg text-mist">
                        <template v-if="isSignedIn"
                            >Head to the studio and start generating.</template
                        >
                        <template v-else
                            >Sign up and get {{ freeCredit }} of free credit to
                            try it.</template
                        >
                    </p>
                    <Link
                        :href="isSignedIn ? create() : register()"
                        class="mt-10 inline-flex items-center gap-2 rounded-lg bg-signal-blue px-6 py-3.5 text-sm text-paper transition-colors hover:bg-signal-blue/90"
                    >
                        {{
                            isSignedIn ? 'Open studio' : 'Create a free account'
                        }}
                        <ArrowRight class="size-4" />
                    </Link>
                </div>
            </section>
        </main>

        <footer class="border-t border-[#1b2050] bg-midnight-ink">
            <div
                class="mx-auto flex max-w-[1200px] flex-wrap justify-between gap-2 px-4 py-6 data-label text-fog sm:px-6"
            >
                <span>Images by Pixelforge, a simulated provider</span>
                <span>No real payments are taken</span>
            </div>
        </footer>
    </div>
</template>
