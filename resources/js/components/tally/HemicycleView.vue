<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import MemberChip from '@/components/tally/MemberChip.vue';
import { Button } from '@/components/ui/button';
import { useMemberPointer } from '@/composables/useMemberPointer';
import { stanceStyle } from '@/composables/useStanceStyle';
import type { OurPosition, Stance } from '@/lib/tally';
import type { AssessmentState, Member, SeatMap } from '@/types';

const props = defineProps<{
    seatMap: SeatMap | null;
    members: Member[];
    visible: Set<number>;
    stanceOf: (id: number) => Stance;
    assessmentOf: (id: number) => AssessmentState | undefined;
    selected: Set<number>;
    ourPosition: OurPosition;
    canAssess: boolean;
    /** Instead of the stance, e.g. the official decision (D-097). */
    labelOf?: (id: number) => string;
}>();
const emit = defineEmits<{
    cycle: [id: number];
    set: [ids: number[], stance: Stance];
    toggle: [id: number];
    open: [id: number];
    select: [ids: number[]];
}>();

const pointer = useMemberPointer({
    cycle: (id) => emit('cycle', id),
    toggle: (id) => emit('toggle', id),
    open: (id) => emit('open', id),
});

const RADIUS = 9;
const bySeat = computed(
    () =>
        new Map(
            props.members
                .filter((m) => m.seat !== null)
                .map((m) => [m.seat as number, m]),
        ),
);
const seatNumbers = computed(
    () => new Set(props.seatMap?.seats.map((s) => s.seat) ?? []),
);
// Fallback (D-017): members whose seat isn't on the map.
const withoutSeat = computed(() =>
    props.members.filter(
        (m) => m.seat === null || !seatNumbers.value.has(m.seat),
    ),
);

// Crop to the seats, with a margin.
const viewBox = computed(() => {
    const seats = props.seatMap?.seats ?? [];
    if (seats.length === 0) return '0 0 100 100';
    const xs = seats.map((s) => s.x);
    const ys = seats.map((s) => s.y);
    const pad = 20;
    const minX = Math.min(...xs) - pad;
    const minY = Math.min(...ys) - pad;
    return `${minX} ${minY} ${Math.max(...xs) - minX + pad} ${Math.max(...ys) - minY + pad}`;
});

const zoom = ref(1);
const showPortraits = computed(() => zoom.value >= 2.5);

// Lasso: drag on the empty plan to select every seat inside the rectangle.
const svg = ref<SVGSVGElement | null>(null);
const lasso = ref<{ x1: number; y1: number; x2: number; y2: number } | null>(
    null,
);
const toSvg = (event: PointerEvent) => {
    const point = svg.value!.createSVGPoint();
    point.x = event.clientX;
    point.y = event.clientY;
    return point.matrixTransform(svg.value!.getScreenCTM()!.inverse());
};
const onPointerDown = (event: PointerEvent) => {
    if ((event.target as Element).closest('[data-seat]') || event.button !== 0)
        return;
    const p = toSvg(event);
    lasso.value = { x1: p.x, y1: p.y, x2: p.x, y2: p.y };
    (event.currentTarget as Element).setPointerCapture(event.pointerId);
};
const onPointerMove = (event: PointerEvent) => {
    if (!lasso.value) return;
    const p = toSvg(event);
    lasso.value = { ...lasso.value, x2: p.x, y2: p.y };
};
const onPointerUp = () => {
    const l = lasso.value;
    lasso.value = null;
    if (!l || (Math.abs(l.x2 - l.x1) < 4 && Math.abs(l.y2 - l.y1) < 4)) return;
    const [minX, maxX] = [Math.min(l.x1, l.x2), Math.max(l.x1, l.x2)];
    const [minY, maxY] = [Math.min(l.y1, l.y2), Math.max(l.y1, l.y2)];
    const ids = (props.seatMap?.seats ?? [])
        .filter((s) => s.x >= minX && s.x <= maxX && s.y >= minY && s.y <= maxY)
        .map((s) => bySeat.value.get(s.seat)?.id)
        .filter(
            (id): id is number => id !== undefined && props.visible.has(id),
        );
    emit('select', ids);
};
</script>

<template>
    <div class="space-y-3">
        <div class="flex items-center gap-2 text-xs text-muted-foreground">
            <Button
                variant="outline"
                size="icon"
                :aria-label="$t('tally.hemicycle.zoomOut')"
                :disabled="zoom <= 1"
                @click="zoom = Math.max(1, zoom - 0.5)"
                ><Minus class="size-4"
            /></Button>
            <Button
                variant="outline"
                size="icon"
                :aria-label="$t('tally.hemicycle.zoomIn')"
                :disabled="zoom >= 4"
                @click="zoom = Math.min(4, zoom + 0.5)"
                ><Plus class="size-4"
            /></Button>
            <span>{{ $t('tally.hemicycle.help') }}</span>
        </div>

        <p v-if="!seatMap" class="text-sm text-muted-foreground">
            {{ $t('tally.hemicycle.noMap') }}
        </p>
        <div v-else class="overflow-auto rounded-lg border bg-card">
            <svg
                ref="svg"
                :viewBox="viewBox"
                :style="{ width: `${zoom * 100}%` }"
                class="block touch-none select-none"
                role="img"
                :aria-label="$t('tally.hemicycle.label')"
                @pointerdown="onPointerDown"
                @pointermove="onPointerMove"
                @pointerup="onPointerUp"
            >
                <defs>
                    <clipPath id="seat-clip">
                        <circle :r="RADIUS - 1.5" />
                    </clipPath>
                </defs>
                <g
                    v-for="seat in seatMap.seats"
                    :key="seat.seat"
                    :transform="`translate(${seat.x} ${seat.y})`"
                >
                    <template v-if="bySeat.get(seat.seat)">
                        <g
                            :data-seat="seat.seat"
                            :data-member="bySeat.get(seat.seat)!.id"
                            class="cursor-pointer"
                            :opacity="
                                visible.has(bySeat.get(seat.seat)!.id) ? 1 : 0.2
                            "
                            @click="
                                pointer.onClick(
                                    $event,
                                    bySeat.get(seat.seat)!.id,
                                )
                            "
                            @contextmenu="
                                pointer.onContextMenu(
                                    $event,
                                    bySeat.get(seat.seat)!.id,
                                )
                            "
                            @touchstart.passive="
                                pointer.onTouchStart(bySeat.get(seat.seat)!.id)
                            "
                            @touchend="pointer.onTouchEnd()"
                        >
                            <title>
                                {{ bySeat.get(seat.seat)!.name }} ({{
                                    bySeat.get(seat.seat)!.parlGroup
                                        ?.abbreviation
                                }}, {{ seat.canton }}):
                                {{
                                    labelOf?.(bySeat.get(seat.seat)!.id) ??
                                    $t(
                                        `tally.stances.${stanceOf(bySeat.get(seat.seat)!.id)}`,
                                    )
                                }}
                            </title>
                            <circle
                                v-if="selected.has(bySeat.get(seat.seat)!.id)"
                                :r="RADIUS + 3"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            />
                            <circle
                                :r="RADIUS"
                                :fill="
                                    stanceStyle(
                                        stanceOf(bySeat.get(seat.seat)!.id),
                                        ourPosition,
                                    ).fill
                                "
                                :stroke="
                                    bySeat.get(seat.seat)!.parlGroup?.color ??
                                    '#9ca3af'
                                "
                                stroke-width="3"
                            />
                            <image
                                v-if="
                                    showPortraits &&
                                    bySeat.get(seat.seat)!.portrait
                                "
                                :href="bySeat.get(seat.seat)!.portrait!"
                                :x="-(RADIUS - 1.5)"
                                :y="-(RADIUS - 1.5)"
                                :width="(RADIUS - 1.5) * 2"
                                :height="(RADIUS - 1.5) * 2"
                                clip-path="url(#seat-clip)"
                                preserveAspectRatio="xMidYMid slice"
                                opacity="0.85"
                            />
                            <text
                                v-if="bySeat.get(seat.seat)!.isPresident"
                                y="3.5"
                                text-anchor="middle"
                                font-size="9"
                                fill="#111827"
                            >
                                ★
                            </text>
                        </g>
                    </template>
                    <circle
                        v-else
                        :r="RADIUS"
                        fill="none"
                        stroke="#9ca3af"
                        stroke-dasharray="2 2"
                        :data-vacant="seat.seat"
                    >
                        <title>
                            {{
                                $t('tally.hemicycle.vacant', {
                                    seat: seat.seat,
                                    canton: seat.canton,
                                })
                            }}
                        </title>
                    </circle>
                </g>
                <rect
                    v-if="lasso"
                    :x="Math.min(lasso.x1, lasso.x2)"
                    :y="Math.min(lasso.y1, lasso.y2)"
                    :width="Math.abs(lasso.x2 - lasso.x1)"
                    :height="Math.abs(lasso.y2 - lasso.y1)"
                    fill="currentColor"
                    fill-opacity="0.08"
                    stroke="currentColor"
                    stroke-dasharray="4 2"
                />
            </svg>
        </div>
        <p v-if="showPortraits" class="text-xs text-muted-foreground">
            {{ $t('tally.portraitCredit') }}
        </p>

        <div v-if="withoutSeat.length" class="space-y-1">
            <p class="text-xs text-muted-foreground">
                {{ $t('tally.hemicycle.withoutSeat') }}
            </p>
            <div class="flex flex-wrap gap-1">
                <MemberChip
                    v-for="member in withoutSeat"
                    :key="member.id"
                    :member="member"
                    :stance="stanceOf(member.id)"
                    :our-position="ourPosition"
                    :selected="selected.has(member.id)"
                    :label="labelOf?.(member.id)"
                    @click="pointer.onClick($event, member.id)"
                    @contextmenu="pointer.onContextMenu($event, member.id)"
                />
            </div>
        </div>
    </div>
</template>
