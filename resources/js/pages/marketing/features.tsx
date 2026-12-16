import CallToAction from '@/components/marketing/call-to-action';
import PageHero from '@/components/marketing/page-hero';
import MarketingLayout from '@/layouts/marketing-layout';

const featureGroups = [
    {
        id: 'servers',
        title: 'Servers',
        summary:
            'Create them in your own cloud account, or connect a machine you already run.',
        items: [
            {
                title: 'Five ways to get a server',
                description:
                    'Create servers on DigitalOcean, Hetzner, Vultr, or AWS from one form, or connect any Ubuntu server over SSH.',
            },
            {
                title: 'Roles that fit your architecture',
                description:
                    'App, web, worker, database, and cache servers, each installed with exactly what that role needs.',
            },
            {
                title: 'The stack, configured',
                description:
                    'Nginx, PHP-FPM, MySQL, PostgreSQL or MariaDB, Redis, Supervisor, and Node, installed and tuned for production.',
            },
            {
                title: 'Multiple PHP versions',
                description:
                    'Install several PHP versions side by side, set the default, adjust settings, and manage extensions.',
            },
            {
                title: 'Private connections',
                description:
                    'Let web and worker servers reach a database or Redis server, with firewall rules opened only for them.',
            },
            {
                title: 'Live metrics',
                description:
                    'CPU, memory, and disk usage for every server, collected automatically and refreshed on demand.',
            },
        ],
    },
    {
        id: 'deployments',
        title: 'Apps and deployments',
        summary:
            'Push your code. flitops gets it from the repository to production.',
        items: [
            {
                title: 'Push to deploy',
                description:
                    'Connect GitHub, GitLab, Bitbucket, or any Git remote. Deploy on every push, or by webhook from your CI.',
            },
            {
                title: 'Zero-downtime releases',
                description:
                    'Each deploy builds in a fresh release directory and switches over atomically when it is ready.',
            },
            {
                title: 'One-click rollback',
                description:
                    'Return to any previous release instantly, without rebuilding.',
            },
            {
                title: 'Streaming deploy logs',
                description:
                    'Watch every step of a deployment as it happens, and see exactly where something failed.',
            },
            {
                title: 'Editable deploy scripts',
                description:
                    'Sensible defaults for Laravel, Symfony, WordPress, PHP, and static sites, editable whenever you need more.',
            },
            {
                title: 'Environment management',
                description:
                    'Edit your .env from the dashboard. Values are encrypted at rest and written to the server on save.',
            },
        ],
    },
    {
        id: 'domains',
        title: 'Domains and SSL',
        summary:
            'Certificates that get issued and renewed without you thinking about them.',
        items: [
            {
                title: 'Automatic certificates',
                description:
                    "Free Let's Encrypt certificates for every domain, issued once DNS is verified.",
            },
            {
                title: 'Renewal you can trust',
                description:
                    'Renewals run well ahead of expiry, and you are alerted if a certificate ever needs attention.',
            },
            {
                title: 'Nginx, editable and versioned',
                description:
                    'Edit each app’s Nginx files in the browser with full history, and restore any earlier version.',
            },
        ],
    },
    {
        id: 'data',
        title: 'Databases and backups',
        summary: 'The part of your stack you can least afford to lose.',
        items: [
            {
                title: 'Databases and users',
                description:
                    'Create databases and users with scoped permissions, and copy connection details when you need them.',
            },
            {
                title: 'Scheduled backups',
                description:
                    'Back up databases on a schedule to Amazon S3 or Cloudflare R2, with retention you control.',
            },
            {
                title: 'Restore in a click',
                description:
                    'Restore any backup onto its database, or download it to inspect locally.',
            },
            {
                title: 'Import existing data',
                description:
                    'Bring an existing database dump with you and import it straight into a new database.',
            },
        ],
    },
    {
        id: 'operations',
        title: 'Processes and operations',
        summary: 'What keeps an app running between deploys.',
        items: [
            {
                title: 'Queue workers and daemons',
                description:
                    'Run Horizon, queue workers, Reverb, or any long-running process under Supervisor, restarted on failure.',
            },
            {
                title: 'Scheduled jobs',
                description:
                    'Create, pause, and resume cron jobs without touching a crontab.',
            },
            {
                title: 'Browser terminal',
                description:
                    'Open a full shell on any server from the dashboard, protected by a fresh password confirmation.',
            },
            {
                title: 'Commands and logs',
                description:
                    'Run one-off commands against an app, and read application and server logs without SSH.',
            },
            {
                title: 'Uptime monitoring',
                description:
                    'Every app is checked continuously, so you hear about downtime before your users tell you.',
            },
        ],
    },
    {
        id: 'teams',
        title: 'Teams and access',
        summary:
            'Work on the same servers together, without everyone getting the keys to everything.',
        items: [
            {
                title: 'Teams and invitations',
                description:
                    'Create teams for clients or projects, invite members by email, and switch between them in a click.',
            },
            {
                title: 'Role-based access',
                description:
                    'Owner, admin, developer, and viewer roles decide who can deploy, change servers, or only look.',
            },
            {
                title: 'SSH key management',
                description:
                    'Add your keys once, sync them to servers, and revoke them everywhere at once.',
            },
            {
                title: 'Two-factor authentication',
                description:
                    'Protect every account with an authenticator app and recovery codes.',
            },
        ],
    },
];

export default function Features() {
    return (
        <MarketingLayout
            title="Features"
            description="Everything flitops does to provision servers, deploy applications, and keep them running."
        >
            <PageHero
                lead="Everything a hosting platform does,"
                point="on servers you own."
                description="Here is all of it, grouped by the job it does. Every feature works on servers in your own cloud account, which you pay for directly."
            >
                <nav
                    aria-label="Feature sections"
                    className="mx-auto mt-10 flex max-w-3xl flex-wrap justify-center gap-2"
                >
                    {featureGroups.map((group) => (
                        <a
                            key={group.id}
                            href={`#${group.id}`}
                            className="rounded-full bg-card px-4 py-2 text-sm font-medium shadow-card transition-colors hover:bg-secondary"
                        >
                            {group.title}
                        </a>
                    ))}
                </nav>
            </PageHero>

            <div className="space-y-4 px-3 sm:px-4">
                {featureGroups.map((group) => (
                    <section
                        key={group.id}
                        id={group.id}
                        className="mx-auto grid max-w-7xl scroll-mt-22 gap-10 rounded-3xl bg-card p-7 shadow-card sm:p-12 lg:grid-cols-[1fr_2fr] lg:gap-20"
                    >
                        <div className="lg:sticky lg:top-28 lg:self-start">
                            <h2 className="text-3xl font-medium tracking-[-0.02em]">
                                {group.title}
                            </h2>
                            <p className="mt-3 max-w-sm text-lg leading-relaxed text-muted-foreground">
                                {group.summary}
                            </p>
                        </div>
                        <dl className="grid gap-x-10 gap-y-9 sm:grid-cols-2">
                            {group.items.map((item) => (
                                <div key={item.title}>
                                    <dt className="text-lg font-medium tracking-tight">
                                        {item.title}
                                    </dt>
                                    <dd className="mt-2 leading-relaxed text-muted-foreground">
                                        {item.description}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                ))}
            </div>

            <CallToAction />
        </MarketingLayout>
    );
}
