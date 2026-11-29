import { onUnmounted, watch, type Ref } from 'vue';

const FOCUSABLE =
    'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function useDialog(
    open: Ref<boolean>,
    panel: Ref<HTMLElement | null>,
    close: () => void,
): void {
    let previous: HTMLElement | null = null;

    function onKeydown(event: KeyboardEvent): void {
        if (!open.value) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }

        if (event.key !== 'Tab' || !panel.value) {
            return;
        }

        const items = [...panel.value.querySelectorAll<HTMLElement>(FOCUSABLE)];
        if (items.length === 0) {
            return;
        }

        const first = items[0];
        const last = items[items.length - 1];
        const active = document.activeElement;

        if (
            event.shiftKey &&
            (active === first || !panel.value.contains(active))
        ) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    }

    watch(open, (isOpen) => {
        if (isOpen) {
            previous = document.activeElement as HTMLElement | null;
            requestAnimationFrame(() => {
                panel.value?.querySelector<HTMLElement>(FOCUSABLE)?.focus();
            });
        } else {
            previous?.focus();
            previous = null;
        }
    });

    document.addEventListener('keydown', onKeydown);
    onUnmounted(() => document.removeEventListener('keydown', onKeydown));
}
