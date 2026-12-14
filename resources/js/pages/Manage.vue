<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, ref } from 'vue';
import AppShell from '../Components/AppShell.vue';
import DateField from '../Components/DateField.vue';

const props = defineProps({
    qr: { type: Object, required: true },
    filters: { type: Object, required: true },
    total: { type: Number, required: true },
    days: { type: Array, required: true },
    places: { type: Array, required: true },
    devices: { type: Array, required: true },
    scans: { type: Array, required: true },
    pagination: { type: Object, required: true },
});

const dari = ref(props.filters.from);
const sampai = ref(props.filters.to);
const peak = computed(() => Math.max(1, ...props.days.map((day) => day.count)));
const busiestPlace = computed(() => Math.max(1, ...props.places.map((place) => place.count)));
const axis = computed(() => {
    const mid = Math.round(peak.value / 2);

    return mid === 0 || mid === peak.value ? [peak.value, 0] : [peak.value, mid, 0];
});
const busiestDay = computed(() => props.days.reduce((best, day) => (day.count > best.count ? day : best), props.days[0] ?? { count: 0, label: '—' }));
const busiestDevice = computed(() => Math.max(1, ...props.devices.map((device) => device.count)));
const scanWindow = computed(() => {
    if (!props.pagination.total) {
        return '';
    }

    const start = (props.pagination.current - 1) * props.pagination.per_page + 1;
    const end = Math.min(props.pagination.total, props.pagination.current * props.pagination.per_page);

    return `${start}–${end} of ${props.pagination.total}`;
});

function showTick(index) {
    const total = props.days.length;

    if (total <= 16) {
        return true;
    }

    const step = Math.ceil(total / 8);

    return index % step === 0 || index === total - 1;
}

function dayNumber(date) {
    return date.slice(8);
}

function formatDay(date) {
    if (!date) {
        return '—';
    }

    return new Intl.DateTimeFormat('en', { day: 'numeric', month: 'short' }).format(new Date(`${date}T00:00:00`));
}

function tickMonth(date, index) {
    if (!showTick(index)) {
        return '';
    }

    const month = date.slice(0, 7);
    const previous = props.days.slice(0, index).findLast((day, dayIndex) => showTick(dayIndex) && day.date.slice(0, 7) === month);

    if (previous) {
        return '';
    }

    return new Intl.DateTimeFormat('en', { month: 'short' }).format(new Date(`${date}T00:00:00`));
}

function barHeight(count) {
    if (!count) {
        return '3px';
    }

    return `${Math.max(8, (count / peak.value) * 100)}%`;
}

function visit(page, onlyScans) {
    router.get(`/manage/${props.qr.code}`, {
        from: dari.value,
        to: sampai.value,
        page,
    }, {
        preserveScroll: true,
        preserveState: true,
        only: onlyScans ? ['scans', 'pagination'] : undefined,
    });
}

function apply() {
    visit(1, false);
}

function goTo(page) {
    if (page < 1 || page > props.pagination.last || page === props.pagination.current) {
        return;
    }

    visit(page, true);
}

function formatTime(value) {
    return new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}
</script>

<template>
    <Head :title="`${qr.title} analytics`" />
    <AppShell>
        <div class="flex flex-col gap-3 lg:h-[calc(100dvh-6.25rem)] lg:overflow-hidden">
            <div class="flex shrink-0 flex-wrap items-end justify-between gap-3">
                <div>
                    <Link href="/" class="text-sm text-[#7a2030]">Projects</Link>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ qr.title }}</h1>
                    <p class="mt-1 text-sm text-[#6d6a7a]">{{ qr.type_label }} · {{ qr.scans }} scans</p>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <form class="flex flex-wrap items-end gap-3" @submit.prevent="apply">
                        <DateField v-model="dari" label="From" />
                        <DateField v-model="sampai" label="To" />
                        <button type="submit" class="cursor-pointer rounded-full bg-[#7a2030] px-4 py-2 text-sm font-medium text-white">View</button>
                    </form>
                    <Link v-if="qr.can_edit" :href="qr.edit_url" class="rounded-full border border-[#e6e7ee] bg-white px-4 py-2 text-sm font-medium">Edit</Link>
                </div>
            </div>

            <div class="grid shrink-0 gap-3 sm:grid-cols-3">
                <article class="rounded-2xl border border-[#e6e7ee] bg-white px-4 py-3">
                    <p class="text-xs font-medium tracking-wide text-[#8a8794] uppercase">In this range</p>
                    <p class="mt-1 text-2xl font-semibold tracking-tight text-[#7a2030] tabular-nums">{{ total }}</p>
                </article>
                <article class="rounded-2xl border border-[#e6e7ee] bg-white px-4 py-3">
                    <p class="text-xs font-medium tracking-wide text-[#8a8794] uppercase">Busiest day</p>
                    <p class="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{{ busiestDay?.count ?? 0 }} <span class="text-sm font-medium text-[#6d6a7a]">{{ formatDay(busiestDay?.date) }}</span></p>
                </article>
                <article class="rounded-2xl border border-[#e6e7ee] bg-white px-4 py-3">
                    <p class="text-xs font-medium tracking-wide text-[#8a8794] uppercase">Places</p>
                    <p class="mt-1 text-2xl font-semibold tracking-tight tabular-nums">{{ places.length }}</p>
                </article>
            </div>

            <div class="grid min-h-0 flex-1 gap-3 lg:grid-cols-[minmax(0,1fr)_22rem] lg:grid-rows-[minmax(0,1fr)]">
                <section class="flex h-72 flex-col rounded-3xl border border-[#e6e7ee] bg-white p-4 lg:h-full lg:min-h-0">
                    <div class="flex shrink-0 items-baseline justify-between gap-3">
                        <h2 class="text-base font-semibold">Scans by date</h2>
                        <p class="text-xs text-[#8a8794]">{{ days.length }} days</p>
                    </div>
                    <div class="mt-3 grid min-h-0 flex-1 grid-cols-[2.25rem_minmax(0,1fr)] grid-rows-[minmax(0,1fr)_2.4rem] gap-x-3">
                        <div class="flex flex-col justify-between text-right text-[11px] text-[#8a8794] tabular-nums">
                            <span v-for="tick in axis" :key="tick">{{ tick }}</span>
                        </div>
                        <div class="relative min-h-0">
                            <div class="absolute inset-0 flex flex-col justify-between">
                                <div v-for="tick in axis" :key="tick" class="border-t border-[#f0f1f5]" />
                            </div>
                            <div class="absolute inset-0 flex items-end gap-[3px]">
                                <div v-for="day in days" :key="day.date" class="group relative flex h-full min-w-0 flex-1 items-end">
                                    <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden -translate-x-1/2 rounded-lg bg-[#1c1b22] px-2 py-1 text-[11px] whitespace-nowrap text-white group-hover:block">
                                        {{ formatDay(day.date) }} · {{ day.count }}
                                    </div>
                                    <div
                                        class="w-full rounded-t-md transition-colors"
                                        :class="day.count ? 'bg-[#7a2030] group-hover:bg-[#9b2335]' : 'bg-[#f0d0d5]'"
                                        :style="{ height: barHeight(day.count) }"
                                        :title="`${formatDay(day.date)}: ${day.count}`"
                                    />
                                </div>
                            </div>
                        </div>
                        <div />
                        <div class="flex gap-[3px]">
                            <div v-for="(day, index) in days" :key="`${day.date}-label`" class="min-w-0 flex-1 text-center">
                                <span class="block truncate text-[10px] text-[#6d6a7a] tabular-nums">{{ showTick(index) ? dayNumber(day.date) : '' }}</span>
                                <span class="block h-3 truncate text-[10px] font-medium text-[#7a2030]">{{ tickMonth(day.date, index) }}</span>
                            </div>
                        </div>
                    </div>
                </section>

                <div class="grid h-auto min-h-0 gap-3 lg:h-full lg:grid-rows-[auto_auto_minmax(0,1fr)]">
                    <section class="rounded-3xl border border-[#e6e7ee] bg-white p-4">
                        <h2 class="text-base font-semibold">Locations</h2>
                        <p v-if="places.length === 0" class="mt-3 text-sm text-[#6d6a7a]">No scans in this date range.</p>
                        <ul v-else class="soft-scroll mt-3 grid max-h-36 gap-3 overflow-y-auto pr-1">
                            <li v-for="place in places" :key="place.name">
                                <div class="mb-1.5 flex items-baseline justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-medium">{{ place.name }}</span>
                                    <span class="shrink-0 text-[#6d6a7a] tabular-nums">{{ place.count }}</span>
                                </div>
                                <div class="h-2.5 overflow-hidden rounded-full bg-[#f8e8ea]">
                                    <div class="h-full rounded-full bg-[#7a2030]" :style="{ width: `${Math.max(place.count ? 4 : 0, (place.count / busiestPlace) * 100)}%` }" />
                                </div>
                            </li>
                        </ul>
                    </section>
                    <section class="rounded-3xl border border-[#e6e7ee] bg-white p-4">
                        <h2 class="text-base font-semibold">Devices</h2>
                        <p v-if="devices.length === 0" class="mt-3 text-sm text-[#6d6a7a]">No scans in this date range.</p>
                        <ul v-else class="soft-scroll mt-3 grid max-h-36 gap-3 overflow-y-auto pr-1">
                            <li v-for="device in props.devices" :key="device.name">
                                <div class="mb-1.5 flex items-baseline justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-medium">{{ device.name }}</span>
                                    <span class="shrink-0 text-[#6d6a7a] tabular-nums">{{ device.count }}</span>
                                </div>
                                <div class="h-2.5 overflow-hidden rounded-full bg-[#f8e8ea]">
                                    <div class="h-full rounded-full bg-[#9b2335]" :style="{ width: `${Math.max(4, (device.count / busiestDevice) * 100)}%` }" />
                                </div>
                            </li>
                        </ul>
                    </section>
                    <section class="flex min-h-48 flex-col rounded-3xl border border-[#e6e7ee] bg-white p-4 lg:min-h-0">
                        <div class="flex shrink-0 items-baseline justify-between gap-3">
                            <h2 class="text-base font-semibold">Latest scans</h2>
                            <p v-if="scanWindow" class="text-xs text-[#8a8794] tabular-nums">{{ scanWindow }}</p>
                        </div>
                        <p v-if="scans.length === 0" class="mt-3 text-sm text-[#6d6a7a]">No scans in this date range.</p>
                        <ul v-else class="soft-scroll mt-2 min-h-0 flex-1 divide-y divide-[#f0f1f5] overflow-y-auto pr-1">
                            <li v-for="(scan, index) in scans" :key="`${scan.at}-${index}`" class="grid gap-0.5 py-2.5 text-sm">
                                <span class="font-medium">{{ scan.device }}</span>
                                <span class="text-[#6d6a7a]">{{ scan.location }}</span>
                                <span class="text-xs text-[#8a8794]">{{ formatTime(scan.at) }}</span>
                            </li>
                        </ul>
                        <div v-if="pagination.last > 1" class="mt-3 flex shrink-0 items-center justify-between gap-2">
                            <button type="button" class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-[#e6e7ee] px-3 py-1.5 text-xs font-medium disabled:cursor-default disabled:opacity-40" :disabled="pagination.current <= 1" @click="goTo(pagination.current - 1)">
                                <ChevronLeft :size="14" />
                                Previous
                            </button>
                            <span class="text-xs text-[#6d6a7a] tabular-nums">{{ pagination.current }} / {{ pagination.last }}</span>
                            <button type="button" class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-[#e6e7ee] px-3 py-1.5 text-xs font-medium disabled:cursor-default disabled:opacity-40" :disabled="pagination.current >= pagination.last" @click="goTo(pagination.current + 1)">
                                Next
                                <ChevronRight :size="14" />
                            </button>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </AppShell>
</template>
