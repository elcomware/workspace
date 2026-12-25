import { useEffect, useRef, type ComponentProps } from 'react';

type NativeModalFrameProps = Omit<
    ComponentProps<'dialog'>,
    'open' | 'onCancel' | 'onClick' | 'onPointerDown'
> & {
    onRequestClose: () => void;
};

/**
 * Controlled, mounted-while-open top-layer dialog for feature-owned forms.
 * The caller owns dismissal/dirty/submit handling. Native modality supplies
 * inert background, keyboard focus confinement and Escape cancellation.
 */
export function NativeModalFrame({
    className,
    onRequestClose,
    children,
    ...props
}: NativeModalFrameProps) {
    const ref = useRef<HTMLDialogElement>(null);
    const backdropDown = useRef(false);
    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        const trigger = document.activeElement;
        dialog.showModal();
        // Feature owns the appropriate focus target (a meaningful field on
        // ordinary forms or the safe option on destructive confirmations).
        dialog
            .querySelector<HTMLElement>('[data-dialog-initial-focus]')
            ?.focus({
                preventScroll: true,
            });
        return () => {
            if (dialog.open) dialog.close();
            if (trigger instanceof HTMLElement && trigger.isConnected) {
                trigger.focus({ preventScroll: true });
            }
        };
    }, []);

    function isOutside(dialog: HTMLDialogElement, x: number, y: number) {
        const bounds = dialog.getBoundingClientRect();
        return (
            x < bounds.left ||
            x > bounds.right ||
            y < bounds.top ||
            y > bounds.bottom
        );
    }

    return (
        <dialog
            {...props}
            ref={ref}
            className={`ew-native-dialog ${className ?? ''}`}
            onCancel={(event) => {
                event.preventDefault();
                onRequestClose();
            }}
            onPointerDown={(event) => {
                backdropDown.current =
                    event.target === event.currentTarget &&
                    isOutside(
                        event.currentTarget,
                        event.clientX,
                        event.clientY,
                    );
            }}
            onClick={(event) => {
                const dismiss =
                    backdropDown.current &&
                    event.target === event.currentTarget &&
                    isOutside(
                        event.currentTarget,
                        event.clientX,
                        event.clientY,
                    );
                backdropDown.current = false;
                if (dismiss) onRequestClose();
            }}
        >
            {children}
        </dialog>
    );
}
