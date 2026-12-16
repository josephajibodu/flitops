import { type ReactNode } from 'react';

import SplitHeading from '@/components/marketing/split-heading';

/**
 * The opening band of an inner public page (pricing, security, about, …):
 * a centred two-tone heading, a short paragraph, and anything that belongs
 * right under them, such as a section menu.
 */
export default function PageHero({
    lead,
    point,
    description,
    children,
}: {
    lead: ReactNode;
    point: ReactNode;
    description: ReactNode;
    children?: ReactNode;
}) {
    return (
        <section className="px-6 pt-16 pb-16 sm:pt-24 sm:pb-20 lg:px-8">
            <SplitHeading
                as="h1"
                lead={lead}
                point={point}
                description={description}
            />
            {children}
        </section>
    );
}
