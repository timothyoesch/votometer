/**
 * Pointer gestures shared by all views: click cycles the stance, Ctrl/⌘ or
 * Shift click selects, right click or a long press (touch) opens the details.
 */
export function useMemberPointer(handlers: {
    cycle: (id: number) => void;
    toggle: (id: number) => void;
    open: (id: number) => void;
}) {
    let timer: ReturnType<typeof setTimeout> | undefined;
    let longPressed = false;

    return {
        onClick(event: MouseEvent, id: number) {
            if (longPressed) {
                longPressed = false;
                return;
            }
            if (event.metaKey || event.ctrlKey || event.shiftKey)
                handlers.toggle(id);
            else handlers.cycle(id);
        },
        onContextMenu(event: MouseEvent, id: number) {
            event.preventDefault();
            handlers.open(id);
        },
        onTouchStart(id: number) {
            longPressed = false;
            timer = setTimeout(() => {
                longPressed = true;
                handlers.open(id);
            }, 500);
        },
        onTouchEnd() {
            clearTimeout(timer);
        },
    };
}
