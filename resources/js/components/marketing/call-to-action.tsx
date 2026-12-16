import { Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { trialDays } from '@/config/plans';
import { contact, register } from '@/routes';

/**
 * The closing invitation at the bottom of public pages: a plain dark card
 * with one sentence of why and the two main actions.
 */
export default function CallToAction() {
    return (
        <section className="px-3 pt-24 sm:px-4 sm:pt-32">
            <div className="mx-auto max-w-7xl rounded-[2rem] bg-[#1d1b19] px-6 py-20 text-center text-white sm:rounded-[2.5rem] sm:py-28">
                <h2 className="mx-auto max-w-5xl text-4xl leading-[1.1] font-medium tracking-[-0.025em] text-balance sm:text-6xl">
                    <span className="block text-white/55">
                        Reading about it only goes so far.
                    </span>
                    <span className="block">Try it on a real server.</span>
                </h2>
                <p className="mx-auto mt-6 max-w-xl text-lg leading-relaxed text-pretty text-white/70">
                    Connect a cloud account and deploy your first app in about
                    ten minutes. Free for {trialDays} days, no card needed.
                </p>
                <div className="mt-10 flex flex-col justify-center gap-3 sm:flex-row">
                    <Button
                        asChild
                        size="lg"
                        className="h-12 bg-white bg-none px-7 text-base text-neutral-950 shadow-none hover:bg-white/90"
                    >
                        <Link href={register()}>Start free trial</Link>
                    </Button>
                    <Button
                        asChild
                        size="lg"
                        variant="ghost"
                        className="h-12 px-7 text-base text-white ring-1 ring-white/30 ring-inset hover:bg-white/10 hover:text-white"
                    >
                        <Link href={contact()}>Talk to a person</Link>
                    </Button>
                </div>
            </div>
        </section>
    );
}
