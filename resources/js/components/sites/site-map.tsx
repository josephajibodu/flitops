import { Link } from '@inertiajs/react';
import {
    ArchiveIcon,
    ClockIcon,
    CodeIcon,
    DatabaseIcon,
    FolderIcon,
    GlobeIcon,
    HardDrivesIcon,
    HeartbeatIcon,
    type Icon,
    LightningIcon,
    NetworkIcon,
    PulseIcon,
    QueueIcon,
    ShareNetworkIcon,
    TagIcon,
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

/** How many rows a list card (domains, processes) shows before "+N more". */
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
        processes: string | null;
        database: string | null;
        cache: string | null;
    };
}

function siteProfile(site: Site): SiteProfile {
    const runtime = site.octane_server ? 'octane' : 'php';

    switch (site.project_type) {
        case 'html':
            return {
                runtime: 'static',
                emptyHints: { processes: null, database: null, cache: null },
            };
        case 'wordpress':
            return {
                runtime,
                emptyHints: {
                    processes: 'Run wp-cron on a real schedule',
                    database: 'WordPress needs a MySQL database',
                    cache: 'Add an object cache',
                },
            };
        case 'symfony':
            return {
                runtime,
                emptyHints: {
                    processes: 'Add a Messenger consumer',
                    database: 'Set up a database',
                    cache: 'Add a cache for sessions',
                },
            };
        case 'php':
            return {
                runtime,
                emptyHints: {
                    processes: null,
                    database: 'Set up a database',
                    cache: null,
                },
            };
        default:
            return {
                runtime,
                emptyHints: {
                    processes: 'Add a queue worker or the scheduler',
                    database: 'Set up a database',
                    cache: 'Add a cache for sessions and queues',
                },
            };
    }
}

type NodeKey = 'domains' | 'app' | 'processes' | 'database' | 'cache';

/**
 * A line between two cards. `across` runs from the right edge of one card to
 * the left edge of the next; `down` runs from the bottom of one card to the
 * top of the one under it.
 */
interface Connection {
    from: NodeKey;
    to: NodeKey;
    kind: 'across' | 'down';
    /** Where on the source's edge the line leaves, from 0 (top) to 1 (bottom). */
    fromAt?: number;
    /** Where on the target's edge the line lands, from 0 (top) to 1 (bottom). */
    toAt?: number;
}

const CONNECTIONS: Connection[] = [
    { from: 'domains', to: 'app', kind: 'across' },
    { from: 'app', to: 'processes', kind: 'down' },
    { from: 'app', to: 'database', kind: 'across', fromAt: 0.35 },
    { from: 'app', to: 'cache', kind: 'across', fromAt: 0.65 },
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
    latestBackup: Backup | null;
    cache: CacheSummary | null;
    databaseLink: DatabaseLink | null;
}

/** The cache service (such as Redis) on the site's server. */
export interface CacheSummary {
    type: string;
    type_label: string;
    status: string;
    status_label: string;
    status_color: string;
    version: string | null;
}

/** How the site's server reaches a database that lives on another server. */
export interface DatabaseLink {
    network: 'private' | 'public' | null;
    status: string;
    status_label: string;
}

/**
 * A canvas of the resources a site is wired to, grouped by where they live:
 * the domains in front of it, the server it runs on, and the data it keeps.
 * Like Laravel Cloud's environment view it shows only things that run or
 * store something; settings and history stay on their own pages. Each card
 * opens the page that manages it.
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
    latestBackup,
    cache,
    databaseLink,
}: SiteMapProps) {
    const teamPath = useTeamPath();
    const sitePath = (path: string) =>
        teamPath(`/servers/${server.id}/sites/${site.id}${path}`);

    const { canvasRef, nodeRef, paths } = useConnectorPaths();

    const profile = siteProfile(site);
    const hasDatabase = databaseConnection !== null || usesSqlite;
    const liveCronJobs = cronJobs.filter(
        (cronJob) => cronJob.status !== 'deleting',
    );
    const shows = {
        processes:
            workers.length > 0 ||
            liveCronJobs.length > 0 ||
            profile.emptyHints.processes !== null,
        database: hasDatabase || profile.emptyHints.database !== null,
        // Static files never use a cache, even when the server has one.
        cache:
            profile.runtime !== 'static' &&
            (cache !== null || profile.emptyHints.cache !== null),
    };
    const showsData = shows.database || shows.cache;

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

            <div className="relative grid items-start gap-6 lg:grid-cols-3 lg:gap-x-16">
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
                    <div className="flex flex-col gap-4">
                        <AppCard
                            nodeRef={nodeRef('app')}
                            site={site}
                            runtime={profile.runtime}
                            webServer={server.web_server ?? null}
                        />
                        {shows.processes && (
                            <ProcessesCard
                                nodeRef={nodeRef('processes')}
                                workers={workers}
                                cronJobs={liveCronJobs}
                                emptyHint={profile.emptyHints.processes}
                                href={sitePath('/processes')}
                            />
                        )}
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
                                    backupSchedule={backupSchedule}
                                    latestBackup={latestBackup}
                                    emptyHint={profile.emptyHints.database}
                                    href={sitePath('/database')}
                                />
                            )}
                            {shows.cache && (
                                <CacheCard
                                    nodeRef={nodeRef('cache')}
                                    cache={cache}
                                    emptyHint={profile.emptyHints.cache}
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
                                databaseLink !== null &&
                                databaseLink.network !== 'private'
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

        // The first line leaving a card to the right becomes its trunk. Any
        // later line from the same card branches off the trunk's midpoint
        // rather than leaving the card as a second line.
        const trunks = new Map<NodeKey, { x: number; y: number }>();

        for (const connection of CONNECTIONS) {
            const from = box(connection.from);
            const to = box(connection.to);
            if (!from || !to) {
                continue;
            }

            const key = `${connection.from}-${connection.to}`;

            if (connection.kind === 'down') {
                next.push({
                    key,
                    d: roundedPath([
                        [from.centerX, from.bottom],
                        [from.centerX, to.top],
                    ]),
                });
                continue;
            }

            const fromY = from.top + from.height * (connection.fromAt ?? 0.5);
            const toY = to.top + to.height * (connection.toAt ?? 0.5);
            const middle = (from.right + to.left) / 2;

            const trunk = trunks.get(connection.from);
            if (trunk) {
                next.push({
                    key,
                    d: roundedPath([
                        [trunk.x, trunk.y],
                        [trunk.x, toY],
                        [to.left, toY],
                    ]),
                });
                continue;
            }

            // When the two cards share enough height, run one straight line
            // through that shared band instead of stepping between them.
            const inset = 16;
            const sharedTop = Math.max(from.top, to.top) + inset;
            const sharedBottom = Math.min(from.bottom, to.bottom) - inset;
            if (sharedTop <= sharedBottom) {
                const y = Math.min(
                    Math.max((fromY + toY) / 2, sharedTop),
                    sharedBottom,
                );
                trunks.set(connection.from, { x: middle, y });
                next.push({
                    key,
                    d: roundedPath([
                        [from.right, y],
                        [to.left, y],
                    ]),
                });
                continue;
            }

            trunks.set(connection.from, { x: middle, y: fromY });
            next.push({
                key,
                d: roundedPath([
                    [from.right, fromY],
                    [middle, fromY],
                    [middle, toY],
                    [to.left, toY],
                ]),
            });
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

function relativeTime(iso: string): string {
    return formatDistanceToNow(new Date(iso), { addSuffix: true });
}

/**
 * A short, readable name for a cron job: "Scheduler" for Laravel's scheduler,
 * the artisan command for other artisan jobs, and the command itself
 * otherwise, in code type.
 */
function cronJobLabel(command: string): ReactNode {
    if (command.includes('schedule:run')) {
        return 'Scheduler';
    }

    const artisanCommand = command.match(/artisan\s+([\w:-]+)/)?.[1];

    return (
        <span className="font-mono text-xs">{artisanCommand ?? command}</span>
    );
}

const SSL_STATUS: Record<
    SiteDomain['ssl_status'],
    { health: Health; label: string }
> = {
    valid: { health: 'good', label: 'HTTPS' },
    expiring_soon: { health: 'warning', label: 'SSL expiring' },
    expired: { health: 'bad', label: 'SSL expired' },
    none: { health: 'idle', label: 'No HTTPS' },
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
                    <Status health="idle">No HTTPS</Status>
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

function runtimeLabel(site: Site, runtime: SiteProfile['runtime']): string {
    if (runtime === 'static') {
        return site.single_page_app ? 'Single-page app' : 'Static files';
    }

    if (runtime === 'octane') {
        return `Octane · port ${site.app_port}`;
    }

    return `PHP ${site.php_version}`;
}

function AppCard({
    nodeRef,
    site,
    runtime,
    webServer,
}: {
    nodeRef: RefCallback<HTMLElement>;
    site: Site;
    runtime: SiteProfile['runtime'];
    webServer: string | null;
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
            {webServer && WEB_SERVER_LABELS[webServer] && (
                <Row icon={ShareNetworkIcon} label="Web server">
                    {WEB_SERVER_LABELS[webServer]}
                </Row>
            )}
            <Row icon={CodeIcon} label="Runtime">
                {runtimeLabel(site, runtime)}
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

/** The site's queue workers and cron jobs, as on its Processes tab. */
function ProcessesCard({
    nodeRef,
    workers,
    cronJobs,
    emptyHint,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    workers: Worker[];
    /** The site's cron jobs, leaving out any being deleted. */
    cronJobs: CronJob[];
    emptyHint: string | null;
    href: string;
}) {
    const total = workers.length + cronJobs.length;

    if (total === 0) {
        return (
            <MapCard nodeRef={nodeRef} title="Processes" href={href} empty>
                <EmptyHint>{emptyHint ?? 'Add a worker'}</EmptyHint>
            </MapCard>
        );
    }

    const shownWorkers = workers.slice(0, MAX_LIST_ROWS);
    const shownCronJobs = cronJobs.slice(
        0,
        Math.max(MAX_LIST_ROWS - shownWorkers.length, 1),
    );

    return (
        <MapCard
            nodeRef={nodeRef}
            title="Processes"
            name={String(total)}
            href={href}
        >
            {shownWorkers.map((worker) => (
                <Row
                    key={`worker-${worker.id}`}
                    icon={QueueIcon}
                    label={worker.name}
                >
                    <Status health={workerHealth(worker.status)}>
                        {capitalize(worker.status)}
                    </Status>
                </Row>
            ))}
            {shownCronJobs.map((cronJob) => (
                <Row
                    key={`cron-${cronJob.id}`}
                    icon={ClockIcon}
                    label={cronJobLabel(cronJob.command)}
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
            <MoreRow
                count={total - shownWorkers.length - shownCronJobs.length}
            />
        </MapCard>
    );
}

const LINK_LABELS: Record<string, string> = {
    private: 'Private network',
    public: 'Public internet',
};

/** The backups row of the database card: its schedule and the last run. */
function BackupsRow({
    schedule,
    latestBackup,
}: {
    schedule: BackupSchedule | null;
    latestBackup: Backup | null;
}) {
    if (!schedule || !schedule.enabled) {
        return (
            <Row icon={ArchiveIcon} label="Backups">
                <Status health="idle">{schedule ? 'Paused' : 'Off'}</Status>
            </Row>
        );
    }

    const frequency = capitalize(schedule.frequency);

    if (latestBackup?.status === 'failed') {
        return (
            <Row icon={ArchiveIcon} label="Backups">
                <Status health="bad">Last one failed</Status>
            </Row>
        );
    }

    return (
        <Row icon={ArchiveIcon} label="Backups">
            <Status
                health={
                    !latestBackup
                        ? 'idle'
                        : latestBackup.status === 'completed'
                          ? 'good'
                          : 'busy'
                }
            >
                {latestBackup?.finished_at
                    ? `${frequency} · ${relativeTime(latestBackup.finished_at)}`
                    : latestBackup
                      ? `${frequency} · running`
                      : frequency}
            </Status>
        </Row>
    );
}

function DatabaseCard({
    nodeRef,
    connection,
    link,
    usesSqlite,
    backupSchedule,
    latestBackup,
    emptyHint,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    connection: DatabaseConnection | null;
    /** Set only when the database lives on another server. */
    link: DatabaseLink | null;
    usesSqlite: boolean;
    backupSchedule: BackupSchedule | null;
    latestBackup: Backup | null;
    emptyHint: string | null;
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
                {link && (
                    <>
                        <Row icon={HardDrivesIcon} label="Server">
                            {connection.server.name}
                        </Row>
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
                    </>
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
                <BackupsRow
                    schedule={backupSchedule}
                    latestBackup={latestBackup}
                />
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
                <Row icon={FolderIcon} label="Location">
                    Site folder
                </Row>
                <BackupsRow
                    schedule={backupSchedule}
                    latestBackup={latestBackup}
                />
            </MapCard>
        );
    }

    return (
        <MapCard nodeRef={nodeRef} title="Database" href={href} empty>
            <EmptyHint>{emptyHint ?? 'Set up a database'}</EmptyHint>
        </MapCard>
    );
}

function CacheCard({
    nodeRef,
    cache,
    emptyHint,
    serverName,
    href,
}: {
    nodeRef: RefCallback<HTMLElement>;
    cache: CacheSummary | null;
    emptyHint: string | null;
    serverName: string;
    href: string;
}) {
    if (!cache) {
        return (
            <MapCard nodeRef={nodeRef} title="Cache" href={href} empty>
                <EmptyHint>
                    {emptyHint ?? `No cache on ${serverName}`}
                </EmptyHint>
            </MapCard>
        );
    }

    return (
        <MapCard nodeRef={nodeRef} title="Cache" href={href}>
            <Row icon={LightningIcon} label="Type">
                {cache.type_label}
            </Row>
            <Row icon={PulseIcon} label="Status">
                <Status health={COLOR_HEALTH[cache.status_color] ?? 'idle'}>
                    {cache.status_label}
                </Status>
            </Row>
            {cache.version && (
                <Row icon={TagIcon} label="Version">
                    {cache.version}
                </Row>
            )}
        </MapCard>
    );
}
