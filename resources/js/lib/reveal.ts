import type { ObjectDirective } from 'vue';

const HIDDEN = ['opacity-0', 'translate-y-6'];
const MOVING = ['transition', 'duration-700', 'ease-out'];

const observers = new WeakMap<HTMLElement, IntersectionObserver>();

/**
 * v-reveal: fades an element in when it is scrolled into view. The value is a
 * delay in milliseconds. Only elements below the fold are ever hidden, and only
 * by script, so the page is complete without JavaScript and with
 * «reduce motion».
 */
export const vReveal: ObjectDirective<HTMLElement, number | undefined> = {
    mounted(el, { value: delay = 0 }) {
        if (
            !('IntersectionObserver' in window) ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
            el.getBoundingClientRect().top < window.innerHeight
        ) {
            return;
        }

        el.classList.add(...HIDDEN);
        const observer = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting) {
                    return;
                }
                observer.disconnect();
                el.style.transitionDelay = `${delay}ms`;
                el.classList.add(...MOVING);
                el.classList.remove(...HIDDEN);
                // Give the element back its own transitions (hover).
                setTimeout(() => {
                    el.style.transitionDelay = '';
                    el.classList.remove(...MOVING);
                }, delay + 700);
            },
            { threshold: 0.1 },
        );
        observer.observe(el);
        observers.set(el, observer);
    },
    unmounted(el) {
        observers.get(el)?.disconnect();
    },
};
