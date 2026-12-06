import {
    CheckCircleIcon,
    CircleNotchIcon,
    WarningOctagonIcon,
    XCircleIcon,
} from '@phosphor-icons/react';

import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { type Deployment } from '@/types/deployment';

interface DeploymentStatusIconProps {
    status: Deployment['status'];
    label: string;
    /** Show the status name beside the icon instead of only in a tooltip. */
    showLabel?: boolean;
    className?: string;
}

/**
 * A deployment's status as a single icon, in the style of GitHub Actions:
 * a green check when it finished, a red cross when it failed, a spinning
 * orange ring while it runs, an orange dot while it waits its turn and a
 * grey octagon when it was cancelled.
 */
export function DeploymentStatusIcon({
    status,
    label,
    showLabel = false,
    className,
}: DeploymentStatusIconProps) {
    const icon = <StatusGlyph status={status} />;

    if (showLabel) {
        return (
            <span
                className={cn(
                    'inline-flex items-center gap-1.5 text-sm',
                    className,
                )}
            >
                {icon}
                {label}
            </span>
        );
    }

    return (
        <TooltipProvider>
            <Tooltip>
                <TooltipTrigger asChild>
                    <span className={cn('inline-flex items-center', className)}>
                        {icon}
                        <span className="sr-only">{label}</span>
                    </span>
                </TooltipTrigger>
                <TooltipContent>
                    <p>{label}</p>
                </TooltipContent>
            </Tooltip>
        </TooltipProvider>
    );
}

function StatusGlyph({ status }: { status: Deployment['status'] }) {
    switch (status) {
        case 'finished':
            return (
                <CheckCircleIcon
                    weight="fill"
                    className="size-[18px] shrink-0 text-green-600 dark:text-green-500"
                />
            );
        case 'failed':
            return (
                <XCircleIcon
                    weight="fill"
                    className="size-[18px] shrink-0 text-red-600 dark:text-red-500"
                />
            );
        case 'running':
            return (
                <CircleNotchIcon
                    weight="bold"
                    className="size-[18px] shrink-0 animate-spin text-amber-500"
                />
            );
        case 'cancelled':
            return (
                <WarningOctagonIcon className="size-[18px] shrink-0 text-muted-foreground" />
            );
        default:
            return (
                <span className="flex size-[18px] shrink-0 items-center justify-center">
                    <span className="size-2 rounded-full bg-amber-500" />
                </span>
            );
    }
}
