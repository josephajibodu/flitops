import { type ReactNode } from 'react';

import { cn } from '@/lib/utils';

/**
 * A centred heading in two tones: a quiet grey first line that sets the
 * scene, then the point in full ink. An optional paragraph follows.
 */
export default function SplitHeading({
    lead,
    point,
    description,
    as: Heading = 'h2',
    className,
}: {
    lead: ReactNode;
    point: ReactNode;
    description?: ReactNode;
    as?: 'h1' | 'h2';
    className?: string;
}) {
    return (
        <div
            className={cn(
                'mx-auto text-center',
                Heading === 'h1' ? 'max-w-6xl' : 'max-w-4xl',
                className,
            )}
        >
            <Heading
                className={cn(
                    'font-medium text-balance',
                    Heading === 'h1'
                        ? 'text-[2.75rem] leading-[1.05] tracking-[-0.03em] sm:text-6xl lg:text-7xl'
                        : 'text-4xl leading-[1.1] tracking-[-0.025em] sm:text-5xl',
                )}
            >
                <span className="block text-muted-foreground">{lead}</span>
                <span className="block">{point}</span>
            </Heading>
            {description && (
                <p
                    className={cn(
                        'mx-auto max-w-2xl leading-relaxed text-pretty text-muted-foreground',
                        Heading === 'h1'
                            ? 'mt-8 text-lg sm:text-xl'
                            : 'mt-6 text-lg',
                    )}
                >
                    {description}
                </p>
            )}
        </div>
    );
}
