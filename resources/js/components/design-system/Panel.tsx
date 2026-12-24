/** <Panel title={title} description={summary} actions={buttons} footer={footer}>…</Panel>. All slots optional. */
import type { ComponentProps, ReactNode } from 'react';
export function Panel({
    title,
    description,
    actions,
    footer,
    className = '',
    children,
    ...props
}: Omit<ComponentProps<'section'>, 'title'> & {
    title?: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    footer?: ReactNode;
}) {
    return (
        <section {...props} className={'v-panel ' + className}>
            {(title || description || actions) && (
                <div
                    className={
                        'v-panel-head' + (title ? ' v-card-heading' : '')
                    }
                >
                    <div>
                        {title && <h2>{title}</h2>}
                        {description && <p>{description}</p>}
                    </div>
                    {actions}
                </div>
            )}
            {children}
            {footer && <div className="v-panel-foot">{footer}</div>}
        </section>
    );
}
