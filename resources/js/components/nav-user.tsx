import { usePage } from '@inertiajs/react';
import { CaretUpDownIcon } from '@phosphor-icons/react';

import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { type SharedData } from '@/types';

/**
 * Who is signed in. The whole row opens the account menu (profile, billing,
 * theme, log out); teams are switched from the top of the sidebar.
 */
export function NavUser() {
    const { auth } = usePage<SharedData>().props;
    const { state, isMobile } = useSidebar();
    const getInitials = useInitials();
    const isCollapsed = state === 'collapsed' && !isMobile;

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="gap-2 px-1.5 text-sidebar-accent-foreground group-data-[collapsible=icon]:p-1! data-[state=open]:bg-sidebar-accent"
                            data-test="sidebar-user-menu"
                        >
                            <Avatar className="size-7 shrink-0 overflow-hidden rounded-full">
                                <AvatarImage
                                    src={auth.user.avatar}
                                    alt={auth.user.name}
                                />
                                <AvatarFallback className="bg-neutral-700 text-[11px] font-semibold text-white">
                                    {getInitials(auth.user.name)}
                                </AvatarFallback>
                            </Avatar>
                            <div className="grid min-w-0 flex-1 text-left leading-tight">
                                <span className="truncate text-sm font-medium">
                                    {auth.user.name}
                                </span>
                                <span className="truncate text-xs text-sidebar-foreground/60">
                                    {auth.user.email}
                                </span>
                            </div>
                            <CaretUpDownIcon className="ml-auto size-3.5! shrink-0 text-sidebar-foreground/60" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="w-(--radix-dropdown-menu-trigger-width) min-w-60"
                        side={isCollapsed ? 'right' : 'top'}
                        align={isCollapsed ? 'end' : 'start'}
                        sideOffset={6}
                    >
                        <UserMenuContent user={auth.user} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
