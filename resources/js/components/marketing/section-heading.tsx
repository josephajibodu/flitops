import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * The title and lead paragraph that open a left-aligned section of a public
 * page, with an optional quiet line above the title.
 */
export default function SectionHeading({
    eyebrow,
    title,
    description,
    as: Heading = 'h2',
    className,
}: {
    eyebrow?: string;
    title: ReactNode;
    description?: ReactNode;
    as?: 'h1' | 'h2';
    className?: string;
}) {
    return (
        <div className={cn('max-w-3xl', className)}>
            {eyebrow && <p className="text-muted-foreground">{eyebrow}</p>}
            <Heading
                className={cn(
                    'font-medium text-balance',
                    Heading === 'h1'
                        ? 'text-[2.75rem] leading-[1.05] tracking-[-0.03em] sm:text-6xl'
                        : 'text-4xl leading-[1.1] tracking-[-0.025em] sm:text-5xl',
                    eyebrow && 'mt-3',
                )}
            >
                {title}
            </Heading>
            {description && (
                <p
                    className={cn(
                        'max-w-2xl leading-relaxed text-pretty text-muted-foreground',
                        Heading === 'h1'
                            ? 'mt-7 text-lg sm:text-xl'
                            : 'mt-5 text-lg',
                    )}
                >
                    {description}
                </p>
            )}
        </div>
    );
}
