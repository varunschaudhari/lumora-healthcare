import { useLayoutEffect, useRef, useState } from 'react';

/**
 * Round tick values from 0 up to at least `max`: 0, 1, 2… for small counts,
 * then 0, 5, 10… or 0, 20, 40… and so on, about `count` steps.
 */
export function niceTicks(max: number, count = 4): number[] {
    const top = Math.max(max, count);
    const rough = top / count;
    const magnitude = 10 ** Math.floor(Math.log10(rough));
    const step =
        [1, 2, 2.5, 5, 10].map((m) => m * magnitude).find((s) => s >= rough) ??
        10 * magnitude;
    const ticks: number[] = [];
    for (let value = 0; value < top + step; value += step) {
        ticks.push(Math.round(value * 100) / 100);
        if (value >= top) {
            break;
        }
    }

    return ticks;
}

export function formatCount(value: number): string {
    return value.toLocaleString('en-US');
}

/**
 * Width of an element: measured before the first paint, so a chart draws
 * with the page, then kept up to date as it resizes.
 */
export function useWidth<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);

    useLayoutEffect(() => {
        const element = ref.current;
        if (!element) {
            return;
        }

        setWidth(Math.floor(element.getBoundingClientRect().width));
        const observer = new ResizeObserver(([entry]) =>
            setWidth(Math.floor(entry.contentRect.width)),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return [ref, width] as const;
}

/** Every nth index, so about `wanted` labels fit along an axis. */
export function labelEvery(length: number, wanted: number): number {
    return Math.max(1, Math.ceil(length / Math.max(1, wanted)));
}
