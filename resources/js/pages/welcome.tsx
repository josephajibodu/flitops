import { Link } from '@inertiajs/react';
import { ArrowRightIcon, CheckIcon } from '@phosphor-icons/react';
import { type ReactNode } from 'react';

import CallToAction from '@/components/marketing/call-to-action';
import FaqList, { type FaqItem } from '@/components/marketing/faq-list';
import {
    ProviderVisual,
    ProvisionVisual,
    PushVisual,
} from '@/components/marketing/feature-visuals';
import ProductPreview from '@/components/marketing/product-preview';
import SplitHeading from '@/components/marketing/split-heading';
import TypedWords from '@/components/marketing/typed-words';
import { Button } from '@/components/ui/button';
import { formatPrice, plans, trialNote } from '@/config/plans';
import { useCurrency } from '@/hooks/use-currency';
import MarketingLayout from '@/layouts/marketing-layout';
import {
    contact,
    features,
    login,
    pricing,
    register,
    security,
} from '@/routes';

/** Every kind of app flitops deploys today, typed out in the hero. */
const appKinds = [
    'Laravel app',
    'Symfony app',
    'WordPress app',
    'PHP app',
    'static site',
];

const steps: { title: string; description: string; visual: ReactNode }[] = [
    {
        title: 'Connect your cloud',
        description:
            'Paste an API token from DigitalOcean, Hetzner, Vultr or AWS. Or point us at an Ubuntu server you already have.',
        visual: <ProviderVisual />,
    },
    {
        title: 'Pick a server',
        description:
            'flitops creates it and installs Nginx, PHP, your database, Redis and Node. Locked down before you log in.',
        visual: <ProvisionVisual />,
    },
    {
        title: 'Push your code',
        description:
            'Link a repository. Every push builds a new release and switches over only when it works.',
        visual: <PushVisual />,
    },
];

const chores = [
    {
        title: 'SSL certificates',
        description:
            "Add a domain and we check the DNS, get a Let's Encrypt certificate and renew it well before it runs out.",
    },
    {
        title: 'Database backups',
        description:
            'Scheduled backups to S3 or Cloudflare R2, and a restore button for the day you need one.',
    },
    {
        title: 'Queue workers and cron',
        description:
            'Workers, daemons and scheduled jobs are watched and restarted when they fall over.',
    },
    {
        title: 'Monitoring',
        description:
            'CPU, memory and disk for every server, and an alert when an app stops answering.',
    },
    {
        title: 'A terminal in the browser',
        description:
            'A real shell on any server, for the moments you do need one. It asks for your password first.',
    },
    {
        title: 'Your team',
        description:
            'Invite people as owners, admins, developers or viewers, so nobody gets more access than they need.',
    },
];

const securityPoints = [
    'Each app can run as its own Linux user',
    'Credentials and environment files are encrypted at rest',
    'Secrets stay off the command line and out of process lists',
    'Server host keys are pinned and checked on every connection',
    'Two-factor sign-in and role-based team access',
    'Remove an SSH key from every server in one step',
];

const faqs: FaqItem[] = [
    {
        question: 'Do I need my own cloud account?',
        answer: 'Yes. flitops creates servers inside your DigitalOcean, Hetzner, Vultr or AWS account, or connects to an Ubuntu server you already run. You pay your provider directly, at their prices, and the servers stay yours.',
    },
    {
        question: 'What happens to my servers if I stop using flitops?',
        answer: 'They keep running. Everything flitops sets up is standard Nginx, PHP-FPM, Supervisor and cron on your own machine. There is nothing of ours to remove.',
    },
    {
        question: 'What can I deploy?',
        answer: 'Laravel, Symfony, WordPress, any other PHP app, and static sites. Each comes with a deploy script you can edit, and Node is there for building front-end assets.',
    },
    {
        question: 'Can flitops see my application data?',
        answer: 'We connect to your servers over SSH to set them up and run deployments. Your visitors and your database never pass through us. The credentials we have to keep are encrypted.',
    },
];

export default function Welcome({
    canRegister = true,
}: {
    canRegister?: boolean;
}) {
    const currency = useCurrency();

    return (
        <MarketingLayout
            title="Deploy to servers you own"
            description="flitops sets up servers in your own cloud account, installs PHP, Nginx and your database, and deploys every git push without downtime."
            canRegister={canRegister}
        >
            <section className="px-6 pt-16 sm:pt-24 lg:px-8">
                <SplitHeading
                    as="h1"
                    lead="You shouldn't need a DevOps team"
                    point={
                        <>
                            to run a <TypedWords words={appKinds} />.
                        </>
                    }
                    description="flitops sets up servers in your own cloud account, installs PHP, Nginx and your database, and deploys every git push without downtime. The servers stay yours. We take care of the tedious parts."
                />

                <div className="mt-10 flex flex-col items-center gap-4">
                    <div className="flex flex-col gap-3 sm:flex-row">
                        <Button
                            asChild
                            size="lg"
                            className="h-12 px-7 text-base"
                        >
                            <Link href={canRegister ? register() : login()}>
                                Start free trial
                            </Link>
                        </Button>
                        <Button
                            asChild
                            size="lg"
                            variant="outline"
                            className="h-12 px-7 text-base"
                        >
                            <Link href={pricing()}>See pricing</Link>
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {trialNote(currency)}
                    </p>
                </div>

                <div className="mx-auto mt-16 max-w-7xl rounded-[2rem] bg-brand px-4 pt-4 sm:mt-20 sm:px-10 sm:pt-10 lg:px-16 lg:pt-16">
                    <ProductPreview />
                </div>

                <p className="mx-auto mt-10 max-w-2xl text-center text-pretty text-muted-foreground">
                    Works with your own{' '}
                    <span className="text-foreground">
                        DigitalOcean, Hetzner, Vultr or AWS
                    </span>{' '}
                    account, code from{' '}
                    <span className="text-foreground">
                        GitHub, GitLab or Bitbucket
                    </span>
                    , and any Ubuntu server you already have.
                </p>
            </section>

            <section
                id="how-it-works"
                className="scroll-mt-18 px-6 pt-28 sm:pt-36 lg:px-8"
            >
                <SplitHeading
                    lead="Three steps."
                    point="After that, you just push."
                />

                <ol className="mx-auto mt-14 grid max-w-7xl overflow-hidden rounded-3xl bg-card shadow-card lg:grid-cols-3">
                    {steps.map((step, index) => (
                        <li
                            key={step.title}
                            className="flex flex-col border-border p-7 not-last:border-b sm:p-9 lg:not-last:border-r lg:not-last:border-b-0"
                        >
                            <p className="text-sm text-muted-foreground">
                                Step {index + 1}
                            </p>
                            <h3 className="mt-2 text-2xl font-medium tracking-tight">
                                {step.title}
                            </h3>
                            <p className="mt-3 mb-8 leading-relaxed text-muted-foreground">
                                {step.description}
                            </p>
                            <div className="mt-auto">{step.visual}</div>
                        </li>
                    ))}
                </ol>
            </section>

            <section className="px-6 pt-28 sm:pt-36 lg:px-8">
                <SplitHeading
                    lead="The server chores nobody enjoys."
                    point="Already done for you."
                />

                <div className="mx-auto mt-14 max-w-7xl rounded-3xl bg-card p-2 shadow-card">
                    <dl className="grid sm:grid-cols-2 lg:grid-cols-3">
                        {chores.map((chore) => (
                            <div key={chore.title} className="p-6 sm:p-8">
                                <dt className="text-lg font-medium tracking-tight">
                                    {chore.title}
                                </dt>
                                <dd className="mt-2 leading-relaxed text-muted-foreground">
                                    {chore.description}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <div className="border-t border-border px-6 py-5 sm:px-8">
                        <Link
                            href={features()}
                            className="inline-flex items-center gap-2 font-medium underline-offset-4 hover:underline"
                        >
                            See everything flitops does
                            <ArrowRightIcon className="size-4" />
                        </Link>
                    </div>
                </div>
            </section>

            <section className="px-6 pt-28 sm:pt-36 lg:px-8">
                <SplitHeading
                    lead="Leave whenever you like."
                    point="Your apps keep running."
                    description="Everything flitops sets up is ordinary Nginx, PHP-FPM, Supervisor and cron on your own machine. If you cancel, your servers carry on exactly as they are. There's nothing of ours to rip out, and nothing to migrate away from."
                />
            </section>

            <section className="px-6 pt-28 sm:pt-36 lg:px-8">
                <div className="mx-auto grid max-w-7xl gap-10 rounded-3xl bg-card p-7 shadow-card sm:p-12 lg:grid-cols-2 lg:gap-16">
                    <div>
                        <h2 className="text-4xl leading-[1.1] font-medium tracking-[-0.025em] text-balance sm:text-5xl">
                            Careful by default.
                        </h2>
                        <p className="mt-5 max-w-md text-lg leading-relaxed text-pretty text-muted-foreground">
                            Every server starts locked down. The careful choices
                            are made for you, so there's no checklist to
                            remember.
                        </p>
                        <Link
                            href={security()}
                            className="mt-8 inline-flex items-center gap-2 font-medium underline-offset-4 hover:underline"
                        >
                            How we protect your servers
                            <ArrowRightIcon className="size-4" />
                        </Link>
                    </div>
                    <ul className="self-start border-t border-border">
                        {securityPoints.map((point) => (
                            <li
                                key={point}
                                className="flex gap-4 border-b border-border py-4"
                            >
                                <CheckIcon
                                    weight="bold"
                                    className="mt-1 size-4 shrink-0 text-emerald-600 dark:text-emerald-400"
                                />
                                {point}
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            <section className="px-6 pt-28 sm:pt-36 lg:px-8">
                <SplitHeading
                    lead="One flat price."
                    point="No charge per server."
                    description={trialNote(currency)}
                />

                <ul className="mx-auto mt-14 grid max-w-5xl gap-4 sm:grid-cols-3">
                    {plans.map((plan) => (
                        <li
                            key={plan.key}
                            className="rounded-3xl bg-card p-7 shadow-card"
                        >
                            <p className="font-medium">{plan.name}</p>
                            <p className="mt-4 flex items-baseline gap-1.5">
                                <span className="text-4xl font-medium tracking-tight tabular-nums">
                                    {formatPrice(
                                        plan.prices[currency].monthly,
                                        currency,
                                    )}
                                </span>
                                <span className="text-muted-foreground">
                                    / month
                                </span>
                            </p>
                            <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                                {plan.description}
                            </p>
                        </li>
                    ))}
                </ul>

                <p className="mt-8 text-center">
                    <Link
                        href={pricing()}
                        className="inline-flex items-center gap-2 font-medium underline-offset-4 hover:underline"
                    >
                        Compare plans
                        <ArrowRightIcon className="size-4" />
                    </Link>
                </p>
            </section>

            <section className="px-6 pt-28 sm:pt-36 lg:px-8">
                <div className="mx-auto grid max-w-7xl gap-12 lg:grid-cols-[1fr_1.4fr] lg:gap-20">
                    <div>
                        <h2 className="text-4xl leading-[1.1] font-medium tracking-[-0.025em] text-balance sm:text-5xl">
                            Questions people ask
                        </h2>
                        <p className="mt-5 text-lg leading-relaxed text-muted-foreground">
                            Something else?{' '}
                            <Link
                                href={contact()}
                                className="text-foreground underline underline-offset-4"
                            >
                                Ask us directly
                            </Link>
                            .
                        </p>
                    </div>
                    <FaqList items={faqs} />
                </div>
            </section>

            <CallToAction />
        </MarketingLayout>
    );
}
