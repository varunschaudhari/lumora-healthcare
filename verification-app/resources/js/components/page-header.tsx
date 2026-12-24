import type { ReactNode } from 'react';

/**
 * The title block at the top of every app page.
 */
export function PageHeader({
    eyebrow,
    title,
    description,
    actions,
}: {
    eyebrow?: string;
    title: string;
    description?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0">
                {eyebrow && (
                    <p className="mb-1 text-xs font-bold tracking-[0.08em] text-[#14625F] uppercase">
                        {eyebrow}
                    </p>
                )}
                <h1 className="text-2xl font-extrabold tracking-tight md:text-3xl">
                    {title}
                </h1>
                {description && (
                    <p className="mt-1.5 max-w-3xl text-[15px] text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>
            {actions && (
                <div className="flex flex-wrap items-center gap-2">
                    {actions}
                </div>
            )}
        </div>
    );
}
