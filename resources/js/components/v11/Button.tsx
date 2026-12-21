/** <Button variant="primary|secondary|ghost|danger|icon" size="sm|md" loading />. Defaults to type=button. */
import type { ComponentPropsWithRef } from 'react';
import { LoaderCircle } from 'lucide-react';
export function Button({
    variant = 'secondary',
    size = 'md',
    type = 'button',
    loading = false,
    disabled,
    className = '',
    children,
    ...props
}: ComponentPropsWithRef<'button'> & {
    variant?: 'primary' | 'secondary' | 'ghost' | 'danger' | 'icon';
    size?: 'sm' | 'md';
    loading?: boolean;
}) {
    return (
        <button
            {...props}
            type={type}
            disabled={disabled || loading}
            aria-busy={loading || undefined}
            className={[
                'v-button',
                'v-' + variant,
                'v-size-' + size,
                className,
            ].join(' ')}
        >
            {loading && (
                <LoaderCircle className="animate-spin" size={14} aria-hidden />
            )}
            {children}
        </button>
    );
}
