import { Link } from '@inertiajs/react';
import {
    ArchiveIcon,
    ArrowsClockwiseIcon,
    CalendarIcon,
    ClockCounterClockwiseIcon,
    ClockIcon,
    CloudIcon,
    CodeIcon,
    CpuIcon,
    DatabaseIcon,
    FolderIcon,
    GitBranchIcon,
    GitCommitIcon,
    GlobeIcon,
    HammerIcon,
    HardDrivesIcon,
    HeartbeatIcon,
    type Icon,
    KeyIcon,
    LightningIcon,
    NetworkIcon,
    PulseIcon,
    QueueIcon,
    SignpostIcon,
    StackIcon,
    TagIcon,
    UserIcon,
} from '@phosphor-icons/react';
import { formatDistanceToNow } from 'date-fns';
import {
    type ReactNode,
    type RefCallback,
    useCallback,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';

import { cronFrequencyLabel } from '@/components/processes/processes-panel';
import { usePermission } from '@/hooks/use-permission';
import { useTeamPath } from '@/hooks/use-team-path';
import { cn } from '@/lib/utils';
import { type Backup, type BackupSchedule } from '@/types/backup';
import type { CronJob, DatabaseConnection, Worker } from '@/types/server';
import { type Site } from '@/types/site';
import { type SiteDomain } from '@/types/site-domain';

type Health = 'good' | 'warning' | 'bad' | 'busy' | 'idle';

const HEALTH_DOT: Record<Health, string> = {
    good: 'bg-green-500',
    warning: 'bg-amber-500',
    bad: 'bg-red-500',
    busy: 'bg-blue-500 animate-pulse',
    idle: 'bg-foreground/25',
};

const HEALTH_TEXT: Record<Health, string> = {
    good: 'text-green-700 dark:text-green-400',
    warning: 'text-amber-700 dark:text-amber-400',
    bad: 'text-red-700 dark:text-red-400',
    busy: 'text-blue-700 dark:text-blue-400',
    idle: 'text-muted-foreground',
};

const COLOR_HEALTH: Record<string, Health> = {
    green: 'good',
    teal: 'good',
    blue: 'busy',
    yellow: 'warning',
    orange: 'warning',
    red: 'bad',
    gray: 'idle',
};

const WEB_SERVER_LABELS: Record<string, string> = {
    nginx: 'Nginx',
    caddy: 'Caddy',
};

const DATABASE_TYPE_LABELS: Record<string, string> = {
    mysql: 'MySQL',
    mariadb: 'MariaDB',
    postgresql: 'PostgreSQL',
};

/** How many rows a list card (domains, workers, cron jobs) shows before "+N more". */
const MAX_LIST_ROWS = 3;

/**
 * What a kind of site is expected to have, so the map describes it in its own
 * terms and only suggests what it would use. An empty slot appears when its
 * hint is set; when it's null the slot is left out until the site actually
 * has one (a static site with a worker still shows it).
 */
interface SiteProfile {
    /** How requests reach the site's code. */
    runtime: 'php' | 'octane' | 'static';
    emptyHints: {
        workers: string | null;
        cronJobs: string | null;
        database: string | null;
        redis: string | null;
    };
    /** What Redis is used for, shown beside its title. */
    redisPurpose: string;
    /** Whether to show the environment card when no variables are saved. */
    expectsEnvironment: boolean;
}

function siteProfile(site: Site): SiteProfile {
    const runtime = site.octane_server ? 'octane' : 'php';

    switch (site.project_type) {
        case 'html':
            return {
                runtime: 'static',
                emptyHints: {
                    workers: null,
                    cronJobs: null,
                    database: null,
                    redis: null,
                },
                redisPurpose: 'cache',
                expectsEnvironment: false,
            };
        case 'wordpress':
            return {
                runtime,
                emptyHints: {
                    workers: null,
                    cronJobs: 'Run wp-cron on a real schedule',
                    database: 'WordPress needs a MySQL database',
                    redis: 'Add an object cache',
                },
                redisPurpose: 'object cache',
                expectsEnvironment: false,
            };
        case 'symfony':
            return {
                runtime,
                emptyHints: {
                    workers: 'Add a Messenger consumer',
                    cronJobs: 'Add a scheduled command',
                    database: 'Set up a database',
                    redis: 'For the cache and sessions',
                },
                redisPurpose: 'cache and sessions',
                expectsEnvironment: true,
            };
        case 'php':
            return {
                runtime,
                emptyHints: {
                    workers: null,
                    cronJobs: null,
                    database: 'Set up a database',
                    redis: null,
                },
                redisPurpose: 'cache',
                expectsEnvironment: true,
            };
        default:
            return {
                runtime,
                emptyHints: {
                    workers: 'Add a queue worker',
                    cronJobs: 'Add the scheduler',
                    database: 'Set up a database',
                    redis: 'For cache and queues',
                },
                redisPurpose: 'cache and queues',
                expectsEnvironment: true,
            };
    }
}

type NodeKey =
    | 'domains'
    | 'webServer'
    | 'deployments'
    | 'app'
    | 'workers'
    | 'cronJobs'
    | 'environment'
    | 'database'
    | 'backups'
    | 'redis';

/**
 * A line between two cards. `across` runs from the right edge of one card to
 * the left edge of the next; `down` runs from the bottom of one card to the
 * top of the one under it; `side` leaves the right edge of a card and comes
 * back into the right edge of a card further down, for a card that isn't
 * directly beneath it.
 */
interface Connection {
    from: NodeKey;
    to: NodeKey;
    kind: 'across' | 'down' | 'side';
    /** Where on the source's edge the line leaves, from 0 (top) to 1 (bottom). */
    fromAt?: number;
    /** Where on the target's edge the line lands, from 0 (top) to 1 (bottom). */
    toAt?: number;
}

const CONNECTIONS: Connection[] = [
    { from: 'domains', to: 'webServer', kind: 'across' },
    { from: 'webServer', to: 'app', kind: 'across', toAt: 0.2 },
    { from: 'deployments', to: 'app', kind: 'across', toAt: 0.5 },
    { from: 'environment', to: 'app', kind: 'across', toAt: 0.8 },
    { from: 'app', to: 'database', kind: 'across', fromAt: 0.3 },
    { from: 'app', to: 'redis', kind: 'across', fromAt: 0.55 },
    { from: 'app', to: 'workers', kind: 'down' },
    { from: 'app', to: 'cronJobs', kind: 'side', fromAt: 0.75 },
    { from: 'database', to: 'backups', kind: 'down' },
];

interface SiteMapProps {
    site: Site;
    server: {
        id: number;
        name: string;
        web_server?: string | null;
        provider_label?: string | null;
        region?: string | null;
    };
    domains: SiteDomain[];
    workers: Worker[];
    cronJobs: CronJob[];
    databaseConnection: DatabaseConnection | null;
    usesSqlite: boolean;
    backupSchedule: BackupSchedule | null;
    backupStorageName: string | null;
    latestBackup: Backup | null;
    redis: RedisSummary | null;
    environment: EnvironmentSummary;
    databaseLink: DatabaseLink | null;
}

export interface RedisSummary {
    status: string;
    status_label: string;
    status_color: string;
    version: string | null;
}

export interface EnvironmentSummary {
    variables: number;
    updated_at: string | null;
    updated_by: string | null;
}

/** How the site's server reaches a database that lives on another server. */
export interface DatabaseLink {
    network: 'private' | 'public' | null;
    status: string;
    status_label: string;
}

/**
 * A canvas of everything a site is wired to, grouped by where it lives: the
 * network in front of it, the server it runs on, and the data it keeps. Each
 * card opens the page that manages that part, so the map is another way in,
 * not a replacement.
 */
export function SiteMap({
    site,
    server,
    domains,
    workers,
    cronJobs,
    databaseConnection,
    usesSqlite,
    backupSchedule,
    backupStorageName,
    latestBackup,
    redis,
    environment,
    databaseLink,
}: SiteMapProps) {
    const teamPath = useTeamPath();
    const can = usePermission();
    const sitePath = (path: string) =>
        teamPath(`/servers/${server.id}/sites/${site.id}${path}`);

    const { canvasRef, nodeRef, paths } = useConnectorPaths();

    const profile = siteProfile(site);
    const hasDatabase = databaseConnection !== null || usesSqlite;
    const liveCronJobs = cronJobs.filter(
        (cronJob) => cronJob.status !== 'deleting',
    );
    const shows = {
        environment: profile.expectsEnvironment || environment.variables > 0,
        workers: workers.length > 0 || profile.emptyHints.workers !== null,
        cronJobs:
            liveCronJobs.length > 0 || profile.emptyHints.cronJobs !== null,
        database: hasDatabase || profile.emptyHints.database !== null,
        backups: hasDatabase || backupSchedule !== null,
        // Static files never talk to Redis, even when the server has it.
        redis:
            profile.runtime !== 'static' &&
            (redis !== null || profile.emptyHints.redis !== null),
    };
    const showsData = shows.database || shows.backups || shows.redis;

    return (
        <div
            ref={canvasRef}
            className="relative overflow-hidden rounded-2xl bg-card p-4 shadow-card sm:p-6"
        >
            <div
                aria-hidden
                className="pointer-events-none absolute inset-0 text-foreground/[0.09]"
                style={{
                    backgroundImage:
                        'radial-gradient(currentColor 1px, transparent 1px)',
                    backgroundSize: '18px 18px',
                }}
            />

            <div
                className={cn(
                    'relative grid items-start gap-6 lg:gap-x-12',
                    showsData
                        ? 'lg:grid-cols-[minmax(0,1fr)_minmax(0,2.15fr)_minmax(0,1fr)]'
                        : 'lg:grid-cols-[minmax(0,1fr)_minmax(0,2.4fr)]',
                )}
            >
                <Zone label="Network">
                    <DomainsCard
                        nodeRef={nodeRef('domains')}
                        domains={domains}
                        site={site}
                        href={sitePath('/domains')}
                    />
                </Zone>

                <Zone
                    label={server.name}
                    detail={[server.provider_label, server.region]
                        .filter(Boolean)
                        .join(' · ')}
                    href={teamPath(`/servers/${server.id}`)}
                >
                    <div className="grid gap-4 sm:grid-cols-2 sm:gap-x-8">
                        <div className="flex min-w-0 flex-col gap-4">
                            <WebServerCard
                                nodeRef={nodeRef('webServer')}
                                site={site}
                                runtime={profile.runtime}
                                webServer={server.web_server ?? null}
                                href={sitePath('/nginx')}
                            />
                            <DeploymentsCard
                                nodeRef={nodeRef('deployments')}
                                site={site}
                                href={sitePath('/deployments')}
                                editHref={sitePath('/edit')}
                            />
                            {shows.environment && (
                                <EnvironmentCard
                                    nodeRef={nodeRef('environment')}
                                    environment={environment}
                                    href={
                                        can('view_secrets')
                                            ? sitePath('/environment')
                                            : undefined
                                    }
                                />
                            )}
                        </div>
                        <div className="flex min-w-0 flex-col gap-4 lg:pr-3">
                            <AppCard nodeRef={nodeRef('app')} site={site} />
                            {shows.workers && (
                                <WorkersCard
                                    nodeRef={nodeRef('workers')}
                                    workers={workers}
                                    emptyHint={profile.emptyHints.workers}
                                    href={sitePath('/processes')}
                                />
                            )}
                            {shows.cronJobs && (
                                <CronJobsCard
                                    nodeRef={nodeRef('cronJobs')}
                                    cronJobs={liveCronJobs}
                                    emptyHint={profile.emptyHints.cronJobs}
                                    href={sitePath('/processes')}
                                />
                            )}
                        </div>
                    </div>
                </Zone>

                {showsData && (
                    <Zone label="Data">
                        <div className="flex flex-col gap-4">
                            {shows.database && (
                                <DatabaseCard
                                    nodeRef={nodeRef('database')}
                                    connection={databaseConnection}
                                    link={databaseLink}
                                    usesSqlite={usesSqlite}
                                    emptyHint={profile.emptyHints.database}
                                    href={sitePath('/database')}
                                />
                            )}
                            {shows.backups && (
                                <BackupsCard
                                    nodeRef={nodeRef('backups')}
                                    schedule={backupSchedule}
                                    storageName={backupStorageName}
                                    latestBackup={latestBackup}
                                    href={sitePath('/database')}
                                />
                            )}
                            {shows.redis && (
                                <RedisCard
                                    nodeRef={nodeRef('redis')}
                                    redis={redis}
                                    purpose={profile.redisPurpose}
                                    emptyHint={profile.emptyHints.redis}
                                    serverName={server.name}
                                    href={teamPath(`/servers/${server.id}`)}
                                />
                            )}
                        </div>
                    </Zone>
                )}
            </div>

            {paths.length > 0 && (
                <svg
                    aria-hidden
                    className="pointer-events-none absolute inset-0 hidden size-full lg:block"
                >
                    {paths.map((path) => (
                        <path
                            key={path.key}
                            d={path.d}
                            fill="none"
                            className="stroke-foreground/25"
                            strokeWidth={1}
                            // A database reached over the public internet
                            // gets a dashed line, so it stands out.
                            strokeDasharray={
                                path.key === 'app-database' &&
                                databaseLink?.network !== 'private' &&
                                databaseLink !== null
                                    ? '4 3'
                                    : undefined
                            }
                        />
                    ))}
                </svg>
            )}
        </div>
    );
}

/**
 * Measures where each card sits inside the canvas and turns CONNECTIONS into
 * SVG paths, again whenever the canvas or a card changes size. Lines are only
 * drawn on wide screens, where the zones sit side by side.
 */
function useConnectorPaths() {
    const canvasRef = useRef<HTMLDivElement | null>(null);
    const nodes = useRef(new Map<NodeKey, HTMLElement>());
    const refCallbacks = useRef(new Map<NodeKey, RefCallback<HTMLElement>>());
    const observerRef = useRef<ResizeObserver | null>(null);
    const [paths, setPaths] = useState<{ key: string; d: string }[]>([]);

    const measure = useCallback(() => {
        const canvas = canvasRef.current;
        if (!canvas || !window.matchMedia('(min-width: 1024px)').matches) {
            setPaths((current) => (current.length === 0 ? current : []));
            return;
        }

        const origin = canvas.getBoundingClientRect();
        const box = (key: NodeKey) => {
            const rect = nodes.current.get(key)?.getBoundingClientRect();

            return rect
                ? {
                      left: rect.left - origin.left,
                      right: rect.right - origin.left,
                      top: rect.top - origin.top,
                      bottom: rect.bottom - origin.top,
                      height: rect.height,
                      centerX: rect.left - origin.left + rect.width / 2,
                  }
                : null;
        };

        const next: { key: string; d: string }[] = [];

        for (const connection of CONNECTIONS) {
            const from = box(connection.from);
            const to = box(connection.to);
            if (!from || !to) {
                continue;
            }

            const fromY = from.top + from.height * (connection.fromAt ?? 0.5);
            const toY = to.top + to.height * (connection.toAt ?? 0.5);

            if (connection.kind === 'down') {
                next.push({
                    key: `${connection.from}-${connection.to}`,
                    d: roundedPath([
                        [from.centerX, from.bottom],
                        [from.centerX, to.top],
                    ]),
                });
            } else if (connection.kind === 'side') {
                const outside = Math.max(from.right, to.right) + 12;
                next.push({
                    key: `${connection.from}-${connection.to}`,
                    d: roundedPath([
                        [from.right, fromY],
                        [outside, fromY],
                        [outside, toY],
                        [to.right, toY],
                    ]),
                });
            } else {
                const middle = (from.right + to.left) / 2;
                next.push({
                    key: `${connection.from}-${connection.to}`,
                    d: roundedPath([
                        [from.right, fromY],
                        [middle, fromY],
                        [middle, toY],
                        [to.left, toY],
                    ]),
                });
            }
        }

        const signature = (list: { key: string; d: string }[]) =>
            list.map((path) => path.d).join('|');
        setPaths((current) =>
            signature(current) === signature(next) ? current : next,
        );
    }, []);

    // The observer reports every card's size as soon as it starts watching
    // it, and again whenever a card or the canvas changes size, so the lines
    // follow cards that fill in, update live, or wrap on a narrower screen.
    useLayoutEffect(() => {
        const observer = new ResizeObserver(measure);
        observerRef.current = observer;
        if (canvasRef.current) {
            observer.observe(canvasRef.current);
        }
        nodes.current.forEach((node) => observer.observe(node));

        return () => {
            observer.disconnect();
            observerRef.current = null;
        };
    }, [measure]);

    const nodeRef = (key: NodeKey): RefCallback<HTMLElement> => {
        let callback = refCallbacks.current.get(key);
        if (!callback) {
            callback = (element) => {
                const previous = nodes.current.get(key);
                if (previous) {
                    observerRef.current?.unobserve(previous);
                    nodes.current.delete(key);
                }
                if (element) {
                    nodes.current.set(key, element);
                    observerRef.current?.observe(element);
                }
            };
            refCallbacks.current.set(key, callback);
        }

        return callback;
    };

    return { canvasRef, nodeRef, paths };
}

/**
 * An SVG path through the given points with softly rounded corners. A corner
 * too tight for the full radius gets a smaller curve.
 */
function roundedPath(points: [number, number][]): string {
    const radius = 8;
    const [startX, startY] = points[0];
    let path = `M ${startX} ${startY}`;

    for (let index = 1; index < points.length; index++) {
        const [x, y] = points[index];
        const next = points[index + 1];

        if (!next) {
            path += ` L ${x} ${y}`;
            break;
        }

        const [previousX, previousY] = points[index - 1];
        const incoming = Math.hypot(x - previousX, y - previousY);
        const outgoing = Math.hypot(next[0] - x, next[1] - y);
        const corner = Math.min(radius, incoming / 2, outgoing / 2);

        if (corner < 0.5) {
            path += ` L ${x} ${y}`;
            continue;
        }

        const beforeX = x - ((x - previousX) / incoming) * corner;
        const beforeY = y - ((y - previousY) / incoming) * corner;
        const afterX = x + ((next[0] - x) / outgoing) * corner;
        const afterY = y + ((next[1] - y) / outgoing) * corner;

        path += ` L ${beforeX} ${beforeY} Q ${x} ${y} ${afterX} ${afterY}`;
    }

    return path;
}

/** A tinted, labelled area grouping the cards that live in one place. */
function Zone({
    label,
    detail,
    href,
    children,
}: {
    label: string;
    detail?: string;
    href?: string;
    children: ReactNode;
}) {
    const heading = (
        <>
            <span className="shrink-0 font-medium text-foreground/80">
                {label}
            </span>
            {detail && <span className="truncate">&nbsp;· {detail}</span>}
        </>
    );

    return (
        <section className="min-w-0 rounded-2xl border border-foreground/[0.06] bg-foreground/[0.025] p-3">
            <div className="mb-3 flex min-w-0 px-1 pt-0.5 text-xs text-muted-foreground">
                {href ? (
                    <Link
                        href={href}
                        className="flex min-w-0 hover:text-foreground"
                    >
                        {heading}
                    </Link>
                ) : (
                    <div className="flex min-w-0">{heading}</div>
                )}
            </div>
            {children}
        </section>
    );
}

interface MapCardProps {
    nodeRef: RefCallback<HTMLElement>;
    title: string;
    /** The name of this particular resource, shown muted after the title. */
    name?: ReactNode;
    href?: string;
    /** Something the site doesn't have yet: a dashed, empty slot. */
    empty?: boolean;
    emphasis?: boolean;
    children: ReactNode;
}

/** One resource on the canvas: a title line and rows of facts about it. */
function MapCard({
    nodeRef,
    title,
    name,
    href,
    empty = false,
    emphasis = false,
    children,
}: MapCardProps) {
    const className = cn(
        'block min-w-0 rounded-xl border bg-card text-sm transition-[border-color,box-shadow]',
        empty ? 'border-dashed border-foreground/20' : 'shadow-xs',
        emphasis && 'border-foreground/20 ring-4 ring-foreground/[0.04]',
        href && 'hover:border-foreground/30 hover:shadow-sm',
    );

    const content = (
        <>
            <div className="flex min-w-0 items-baseline gap-2 px-3.5 py-2.5">
                <span className="shrink-0 font-semibold">{title}</span>
                {name && (
                    <span className="min-w-0 truncate text-muted-foreground">
                        {name}
                    </span>
                )}
            </div>
            <div className="space-y-2 border-t px-3.5 py-3">{children}</div>
        </>
    );

    if (!href) {
        return (
            <div ref={nodeRef} className={className}>
                {content}
            </div>
        );
    }

    return (
        <Link ref={nodeRef} href={href} className={className}>
            {content}
        </Link>
    );
}

/** One fact on a card: a muted label on the left and its value on the right. */
function Row({
    icon: RowIcon,
    label,
    children,
    mono = false,
}: {
    icon: Icon;
    label: ReactNode;
    children: ReactNode;
    mono?: boolean;
}) {
    return (
        <div className="flex min-w-0 items-center justify-between gap-3 text-[13px]">
            <span className="flex min-w-0 items-center gap-2 text-muted-foreground">
                <RowIcon className="size-3.5 shrink-0" />
                <span className="truncate">{label}</span>
            </span>
            <span
                className={cn(
                    'max-w-[60%] shrink-0 truncate text-right font-medium',
                    mono && 'font-mono text-xs',
                )}
            >
                {children}
            </span>
        </div>
    );
}

/** A status value with a coloured dot, such as "● Enabled". */
function Status({ health, children }: { health: Health; children: ReactNode }) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5',
                HEALTH_TEXT[health],
            )}
        >
            <span
                className={cn(
                    'size-1.5 shrink-0 rounded-full',
                    HEALTH_DOT[health],
                )}
            />
            {children}
        </span>
    );
}

/** The muted line inside an empty card saying what would go there. */
function EmptyHint({ children }: { children: ReactNode }) {
    return (
        <p className="text-[13px] text-muted-foreground">
            {children} <span aria-hidden>→</span>
        </p>
    );
}

function MoreRow({ count }: { count: number }) {
    return count > 0 ? (
        <p className="text-xs text-muted-foreground">+{count} more</p>
    ) : null;
}

function capitalize(value: string): string {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

const SSL_STATUS: Record<
    SiteDomain['ssl_status'],
    { health: Health; label: string }
> = {
    valid: { health: 'good', label: 'SSL valid' },
    expiring_soon: { health: 'warning', label: 'Expiring' },
    expired: { health: 'bad', label: 'Expired' },
    none: { health: 'idle', label: 'No SSL' },
};

function DomainsCard({
    nodeRef,
    domains,
    site,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    domains: SiteDomain[];
    site: Site;
    href: string;
}) {
    const activeDomains = domains
        .filter((domain) => domain.status === 'active')
        .sort((a, b) => Number(b.is_primary) - Number(a.is_primary));
    const shown = activeDomains.slice(0, MAX_LIST_ROWS);

    return (
        <MapCard
            nodeRef={nodeRef}
            title="Domains"
            name={String(activeDomains.length || 1)}
            href={href}
        >
            {shown.length === 0 ? (
                <Row icon={GlobeIcon} label={site.domain}>
                    <Status health="idle">No SSL</Status>
                </Row>
            ) : (
                shown.map((domain) => (
                    <Row
                        key={domain.id}
                        icon={GlobeIcon}
                        label={
                            <span
                                className={cn(
                                    domain.is_primary && 'text-foreground',
                                )}
                            >
                                {domain.hostname}
                            </span>
                        }
                    >
                        <Status health={SSL_STATUS[domain.ssl_status].health}>
                            {SSL_STATUS[domain.ssl_status].label}
                        </Status>
                    </Row>
                ))
            )}
            <MoreRow count={activeDomains.length - shown.length} />
        </MapCard>
    );
}

const RUNTIME_HANDLERS: Record<SiteProfile['runtime'], string> = {
    php: 'PHP-FPM',
    octane: 'Octane',
    static: 'Static files',
};

function WebServerCard({
    nodeRef,
    site,
    runtime,
    webServer,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    site: Site;
    runtime: SiteProfile['runtime'];
    webServer: string | null;
    href: string;
}) {
    return (
        <MapCard
            nodeRef={nodeRef}
            title="Web server"
            name={WEB_SERVER_LABELS[webServer ?? '']}
            href={href}
        >
            <Row icon={LightningIcon} label="Serves with">
                {RUNTIME_HANDLERS[runtime]}
            </Row>
            {runtime === 'static' && (
                <Row icon={SignpostIcon} label="Single-page app">
                    <Status health={site.single_page_app ? 'good' : 'idle'}>
                        {site.single_page_app ? 'On' : 'Off'}
                    </Status>
                </Row>
            )}
            {runtime === 'octane' && (
                <Row icon={CpuIcon} label="App port">
                    {site.app_port}
                </Row>
            )}
            {runtime === 'php' && (
                <Row icon={CodeIcon} label="PHP">
                    {site.php_version}
                </Row>
            )}
            <Row icon={FolderIcon} label="Web root" mono>
                {site.web_root.split('/').slice(-2).join('/')}
            </Row>
        </MapCard>
    );
}

function DeploymentsCard({
    nodeRef,
    site,
    href,
    editHref,
}: {
    nodeRef: RefCallback<HTMLElement>;
    site: Site;
    href: string;
    editHref: string;
}) {
    if (!site.repository) {
        return (
            <MapCard
                nodeRef={nodeRef}
                title="Deployments"
                href={editHref}
                empty
            >
                <EmptyHint>Connect a repository</EmptyHint>
            </MapCard>
        );
    }

    const deployment = site.latest_deployment;

    return (
        <MapCard
            nodeRef={nodeRef}
            title="Deployments"
            name={
                <span className="font-mono text-xs">
                    {site.short_repository}
                </span>
            }
            href={href}
        >
            <Row icon={GitBranchIcon} label="Branch" mono>
                {site.branch}
            </Row>
            {site.build_command && (
                <Row icon={HammerIcon} label="Build" mono>
                    {site.build_command}
                </Row>
            )}
            <Row icon={ArrowsClockwiseIcon} label="Auto deploy">
                <Status health={site.auto_deploy ? 'good' : 'idle'}>
                    {site.auto_deploy ? 'Enabled' : 'Off'}
                </Status>
            </Row>
            <Row icon={GitCommitIcon} label="Last deploy">
                {deployment ? (
                    <Status
                        health={COLOR_HEALTH[deployment.status_color] ?? 'idle'}
                    >
                        {deployment.status === 'running'
                            ? 'Deploying'
                            : deployment.finished_at
                              ? formatDistanceToNow(
                                    new Date(deployment.finished_at),
                                    { addSuffix: true },
                                )
                              : deployment.status_label}
                    </Status>
                ) : (
                    <span className="text-muted-foreground">Never</span>
                )}
            </Row>
        </MapCard>
    );
}

function AppCard({
    nodeRef,
    site,
}: {
    nodeRef: RefCallback<HTMLElement>;
    site: Site;
}) {
    const uptimeHealth: Health = site.open_incident
        ? 'bad'
        : (COLOR_HEALTH[site.uptime_status_color ?? ''] ?? 'idle');

    return (
        <MapCard nodeRef={nodeRef} title="App" name={site.domain} emphasis>
            <Row icon={PulseIcon} label="Status">
                <Status health={COLOR_HEALTH[site.status_color] ?? 'idle'}>
                    {site.status_label}
                </Status>
            </Row>
            <Row icon={HeartbeatIcon} label="Uptime">
                <Status health={uptimeHealth}>
                    {site.open_incident
                        ? 'Down'
                        : (site.uptime_status_label ?? 'Not checked')}
                </Status>
            </Row>
            <Row icon={StackIcon} label="Framework">
                {site.framework_label ?? '—'}
            </Row>
        </MapCard>
    );
}

function workerHealth(status: string): Health {
    if (['running', 'active'].includes(status)) {
        return 'good';
    }

    if (['failed', 'crashed', 'error'].includes(status)) {
        return 'bad';
    }

    return ['stopped', 'disabled'].includes(status) ? 'idle' : 'busy';
}

function WorkersCard({
    nodeRef,
    workers,
    emptyHint,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    workers: Worker[];
    emptyHint: string | null;
    href: string;
}) {
    if (workers.length === 0) {
        return (
            <MapCard nodeRef={nodeRef} title="Workers" href={href} empty>
                <EmptyHint>{emptyHint ?? 'Add a worker'}</EmptyHint>
            </MapCard>
        );
    }

    const shown = workers.slice(0, MAX_LIST_ROWS);

    return (
        <MapCard
            nodeRef={nodeRef}
            title="Workers"
            name={String(workers.length)}
            href={href}
        >
            {shown.map((worker) => (
                <Row key={worker.id} icon={QueueIcon} label={worker.name}>
                    <Status health={workerHealth(worker.status)}>
                        {capitalize(worker.status)}
                    </Status>
                </Row>
            ))}
            <MoreRow count={workers.length - shown.length} />
        </MapCard>
    );
}

function CronJobsCard({
    nodeRef,
    cronJobs: live,
    emptyHint,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    /** The site's cron jobs, leaving out any being deleted. */
    cronJobs: CronJob[];
    emptyHint: string | null;
    href: string;
}) {
    if (live.length === 0) {
        return (
            <MapCard nodeRef={nodeRef} title="Cron jobs" href={href} empty>
                <EmptyHint>{emptyHint ?? 'Add a scheduled job'}</EmptyHint>
            </MapCard>
        );
    }

    const shown = live.slice(0, MAX_LIST_ROWS);

    return (
        <MapCard
            nodeRef={nodeRef}
            title="Cron jobs"
            name={String(live.length)}
            href={href}
        >
            {shown.map((cronJob) => (
                <Row
                    key={cronJob.id}
                    icon={ClockIcon}
                    label={
                        <span className="font-mono text-xs">
                            {cronJob.command}
                        </span>
                    }
                >
                    <span
                        className={cn(
                            cronJob.hidden && 'text-muted-foreground',
                        )}
                    >
                        {cronJob.hidden
                            ? 'Disabled'
                            : cronFrequencyLabel(cronJob.frequency)}
                    </span>
                </Row>
            ))}
            <MoreRow count={live.length - shown.length} />
        </MapCard>
    );
}

const LINK_LABELS: Record<string, string> = {
    private: 'Private network',
    public: 'Public internet',
};

function DatabaseCard({
    nodeRef,
    connection,
    link,
    usesSqlite,
    emptyHint,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    connection: DatabaseConnection | null;
    link: DatabaseLink | null;
    emptyHint: string | null;
    usesSqlite: boolean;
    href: string;
}) {
    if (connection) {
        const status = connection.database.status;

        return (
            <MapCard
                nodeRef={nodeRef}
                title="Database"
                name={
                    <span className="font-mono text-xs">
                        {connection.database.name}
                    </span>
                }
                href={href}
            >
                <Row icon={DatabaseIcon} label="Type">
                    {DATABASE_TYPE_LABELS[
                        connection.server.database_type ?? ''
                    ] ?? '—'}
                </Row>
                <Row icon={HardDrivesIcon} label="Server">
                    {connection.server.name}
                </Row>
                {link && (
                    <Row icon={NetworkIcon} label="Reached over">
                        <Status
                            health={
                                link.status !== 'active'
                                    ? link.status === 'pending'
                                        ? 'busy'
                                        : 'bad'
                                    : link.network === 'private'
                                      ? 'good'
                                      : 'warning'
                            }
                        >
                            {link.status === 'active' && link.network
                                ? LINK_LABELS[link.network]
                                : link.status_label}
                        </Status>
                    </Row>
                )}
                <Row icon={PulseIcon} label="Status">
                    <Status
                        health={
                            status === 'ready'
                                ? 'good'
                                : status === 'failed'
                                  ? 'bad'
                                  : 'busy'
                        }
                    >
                        {capitalize(status)}
                    </Status>
                </Row>
            </MapCard>
        );
    }

    if (usesSqlite) {
        return (
            <MapCard
                nodeRef={nodeRef}
                title="Database"
                name="SQLite"
                href={href}
            >
                <Row icon={DatabaseIcon} label="Type">
                    SQLite
                </Row>
                <Row icon={FolderIcon} label="Location">
                    Site folder
                </Row>
            </MapCard>
        );
    }

    return (
        <MapCard nodeRef={nodeRef} title="Database" href={href} empty>
            <EmptyHint>{emptyHint ?? 'Set up a database'}</EmptyHint>
        </MapCard>
    );
}

function BackupsCard({
    nodeRef,
    schedule,
    storageName,
    latestBackup,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    schedule: BackupSchedule | null;
    storageName: string | null;
    latestBackup: Backup | null;
    href: string;
}) {
    if (!schedule) {
        return (
            <MapCard nodeRef={nodeRef} title="Backups" href={href} empty>
                <EmptyHint>Turn on backups</EmptyHint>
            </MapCard>
        );
    }

    const frequency = capitalize(schedule.frequency);

    const lastHealth: Health = !latestBackup
        ? 'idle'
        : latestBackup.status === 'failed'
          ? 'bad'
          : latestBackup.status === 'completed'
            ? 'good'
            : 'busy';

    return (
        <MapCard
            nodeRef={nodeRef}
            title="Backups"
            name={schedule.enabled ? frequency : 'Paused'}
            href={href}
        >
            <Row icon={CalendarIcon} label="Schedule">
                <Status health={schedule.enabled ? 'good' : 'idle'}>
                    {schedule.enabled ? frequency : 'Paused'}
                </Status>
            </Row>
            {storageName && (
                <Row icon={CloudIcon} label="Storage">
                    {storageName}
                </Row>
            )}
            <Row icon={ArchiveIcon} label="Last backup">
                <Status health={lastHealth}>
                    {!latestBackup
                        ? 'None yet'
                        : latestBackup.status === 'failed'
                          ? 'Failed'
                          : latestBackup.finished_at
                            ? formatDistanceToNow(
                                  new Date(latestBackup.finished_at),
                                  { addSuffix: true },
                              )
                            : 'Running'}
                </Status>
            </Row>
        </MapCard>
    );
}

function EnvironmentCard({
    nodeRef,
    environment,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    environment: EnvironmentSummary;
    href?: string;
}) {
    return (
        <MapCard nodeRef={nodeRef} title="Environment" name=".env" href={href}>
            <Row icon={KeyIcon} label="Variables">
                {environment.variables}
            </Row>
            <Row icon={ClockCounterClockwiseIcon} label="Last change">
                {environment.updated_at ? (
                    formatDistanceToNow(new Date(environment.updated_at), {
                        addSuffix: true,
                    })
                ) : (
                    <span className="text-muted-foreground">Never</span>
                )}
            </Row>
            {environment.updated_by && (
                <Row icon={UserIcon} label="Changed by">
                    {environment.updated_by}
                </Row>
            )}
        </MapCard>
    );
}

function RedisCard({
    nodeRef,
    redis,
    purpose,
    emptyHint,
    serverName,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    redis: RedisSummary | null;
    purpose: string;
    emptyHint: string | null;
    serverName: string;
    href: string;
}) {
    if (!redis) {
        return (
            <MapCard nodeRef={nodeRef} title="Redis" href={href} empty>
                <EmptyHint>
                    {emptyHint ?? `Not installed on ${serverName}`}
                </EmptyHint>
            </MapCard>
        );
    }

    return (
        <MapCard nodeRef={nodeRef} title="Redis" name={purpose} href={href}>
            <Row icon={PulseIcon} label="Status">
                <Status health={COLOR_HEALTH[redis.status_color] ?? 'idle'}>
                    {redis.status_label}
                </Status>
            </Row>
            {redis.version && (
                <Row icon={TagIcon} label="Version">
                    {redis.version}
                </Row>
            )}
            <Row icon={HardDrivesIcon} label="Server">
                {serverName}
            </Row>
        </MapCard>
    );
}
