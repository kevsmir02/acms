import { Link } from '@inertiajs/react';
import { Ellipsis } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import { cn } from '@/lib/utils';

export interface PageHeaderOverflowAction {
    label: string;
    href?: string;
    onSelect?: () => void;
    destructive?: boolean;
}

export interface PageHeaderProps {
    title: string;
    titleTranslate?: 'yes' | 'no';
    description?: ReactNode;
    badges?: ReactNode;
    actions?: ReactNode;
    mobilePrimaryAction?: ReactNode;
    mobileOverflowActions?: PageHeaderOverflowAction[];
    authority?: ReactNode;
    variant?: 'staff' | 'member';
    hideInPrint?: boolean;
    className?: string;
}

export function PageHeader({
    title,
    titleTranslate,
    description,
    badges,
    actions,
    mobilePrimaryAction,
    mobileOverflowActions,
    authority,
    variant = 'staff',
    hideInPrint = false,
    className,
}: PageHeaderProps) {
    const isDesktopOrPrint = useIsDesktopOrPrint(768);
    const hasMobileSplit =
        !isDesktopOrPrint &&
        (Boolean(mobilePrimaryAction) ||
            (mobileOverflowActions && mobileOverflowActions.length > 0));

    const regularOverflow =
        mobileOverflowActions?.filter((item) => !item.destructive) ?? [];
    const destructiveOverflow =
        mobileOverflowActions?.filter((item) => item.destructive) ?? [];

    return (
        <div
            className={cn(
                'flex flex-col gap-3',
                hideInPrint && 'print:hidden',
                className,
            )}
        >
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="max-w-full min-w-0 space-y-1">
                    <h1
                        translate={titleTranslate}
                        className={cn(
                            'font-semibold tracking-[-0.011em] [overflow-wrap:anywhere] break-words text-foreground',
                            variant === 'member'
                                ? 'text-[28px]/9'
                                : 'text-2xl/8',
                        )}
                    >
                        {title}
                    </h1>
                    {description ? (
                        <p
                            className={cn(
                                'text-muted-foreground',
                                variant === 'member'
                                    ? 'text-[15px]/6'
                                    : 'text-[13px]/5',
                            )}
                        >
                            {description}
                        </p>
                    ) : null}
                </div>
                {hasMobileSplit ? (
                    <div className="flex w-full items-center gap-2 print:hidden">
                        {mobilePrimaryAction ? (
                            <div className="min-w-0 flex-1 [&>*]:w-full">
                                {mobilePrimaryAction}
                            </div>
                        ) : null}
                        {mobileOverflowActions &&
                        mobileOverflowActions.length > 0 ? (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon-lg"
                                        aria-label="More actions"
                                        className="shrink-0"
                                    >
                                        <Ellipsis
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {regularOverflow.map((item) =>
                                        item.href ? (
                                            <DropdownMenuItem
                                                key={item.label}
                                                asChild
                                            >
                                                <Link href={item.href}>
                                                    {item.label}
                                                </Link>
                                            </DropdownMenuItem>
                                        ) : (
                                            <DropdownMenuItem
                                                key={item.label}
                                                onSelect={item.onSelect}
                                            >
                                                {item.label}
                                            </DropdownMenuItem>
                                        ),
                                    )}
                                    {regularOverflow.length > 0 &&
                                    destructiveOverflow.length > 0 ? (
                                        <DropdownMenuSeparator />
                                    ) : null}
                                    {destructiveOverflow.map((item) =>
                                        item.href ? (
                                            <DropdownMenuItem
                                                key={item.label}
                                                variant="destructive"
                                                asChild
                                            >
                                                <Link href={item.href}>
                                                    {item.label}
                                                </Link>
                                            </DropdownMenuItem>
                                        ) : (
                                            <DropdownMenuItem
                                                key={item.label}
                                                variant="destructive"
                                                onSelect={item.onSelect}
                                            >
                                                {item.label}
                                            </DropdownMenuItem>
                                        ),
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        ) : null}
                    </div>
                ) : actions ? (
                    <div className="flex max-w-full min-w-0 flex-wrap items-center gap-2 max-md:w-full print:hidden">
                        {actions}
                    </div>
                ) : null}
            </div>
            {badges ? (
                <div className="flex flex-wrap items-center gap-1.5">
                    {badges}
                </div>
            ) : null}
            {authority}
        </div>
    );
}
