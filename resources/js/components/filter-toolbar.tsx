import { Link } from '@inertiajs/react';
import { ListFilter, Search } from 'lucide-react';
import {
    type ComponentProps,
    type FormEvent,
    type ReactNode,
    useState,
} from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import { cn } from '@/lib/utils';

export const FILTER_ACTIVE_CLASS =
    'border-primary shadow-[inset_0_0_0_1px_var(--primary)]';

export function filterControlClass(active: boolean, className?: string) {
    return cn(active && FILTER_ACTIVE_CLASS, className);
}

interface SearchFilterInputProps extends ComponentProps<typeof Input> {
    active?: boolean;
    wrapperClassName?: string;
}

export function SearchFilterInput({
    active = false,
    className,
    wrapperClassName,
    ...props
}: SearchFilterInputProps) {
    return (
        <div className={cn('relative', wrapperClassName)}>
            <Search
                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                {...props}
                className={cn('pl-9', active && FILTER_ACTIVE_CLASS, className)}
            />
        </div>
    );
}

interface FilterToolbarProps {
    onSubmit?: (event: FormEvent<HTMLFormElement>) => void;
    action?: string;
    method?: 'get' | 'post';
    ariaLabel?: string;
    formTestId?: string;
    search?: ReactNode;
    filters?: ReactNode;
    mobileFilters?: ReactNode;
    extraActions?: ReactNode;
    activeFilterCount?: number;
    activeFilterLabels?: string[];
    clearHref?: string;
    onClear?: () => void;
    clearAsButton?: boolean;
    clearLabel?: string;
    clearScreenReaderSuffix?: string;
    applyLabel?: string;
    applyScreenReaderSuffix?: string;
    summary?: ReactNode;
    mobileInline?: boolean;
    className?: string;
    children?: ReactNode;
}

export function FilterToolbar({
    onSubmit,
    action,
    method = 'get',
    ariaLabel,
    formTestId,
    search,
    filters,
    mobileFilters,
    extraActions,
    activeFilterCount = 0,
    activeFilterLabels = [],
    clearHref,
    onClear,
    clearAsButton = false,
    clearLabel = 'Clear',
    clearScreenReaderSuffix,
    applyLabel = 'Apply',
    applyScreenReaderSuffix,
    summary,
    mobileInline = false,
    className,
    children,
}: FilterToolbarProps) {
    const [sheetOpen, setSheetOpen] = useState(false);
    const isDesktopOrPrint = useIsDesktopOrPrint(768);

    function handleMobileSubmit(event: FormEvent<HTMLFormElement>) {
        onSubmit?.(event);
        setSheetOpen(false);
    }

    const hasClear = activeFilterCount > 0 && Boolean(clearHref || onClear);
    const echoText =
        activeFilterLabels.length > 0 ? activeFilterLabels.join(' · ') : null;
    const summaryContent =
        summary || echoText ? (
            <>
                {summary}
                {summary && echoText ? ' · ' : null}
                {echoText}
            </>
        ) : null;

    const renderClearAction = (size: 'sm' | 'lg', fullWidth = false) => {
        if (!hasClear) {
            return null;
        }

        const labelNode = (
            <>
                {clearLabel}
                {clearScreenReaderSuffix ? (
                    <span className="sr-only">{clearScreenReaderSuffix}</span>
                ) : null}
            </>
        );

        if (clearHref && !clearAsButton) {
            return (
                <Button
                    asChild
                    variant="ghost"
                    size={size}
                    className={fullWidth ? 'w-full' : undefined}
                    onClick={() => setSheetOpen(false)}
                >
                    <Link href={clearHref}>{labelNode}</Link>
                </Button>
            );
        }

        return (
            <Button
                type="button"
                variant="ghost"
                size={size}
                className={fullWidth ? 'w-full' : undefined}
                onClick={() => {
                    onClear?.();
                    setSheetOpen(false);
                }}
            >
                {labelNode}
            </Button>
        );
    };

    if (children) {
        return (
            <form
                action={action}
                method={method}
                onSubmit={onSubmit}
                role={ariaLabel ? 'search' : undefined}
                aria-label={ariaLabel}
                data-testid={formTestId}
                className={cn(
                    'flex flex-wrap items-center gap-2.5 border-b border-border bg-sunken px-4 py-3 print:hidden',
                    className,
                )}
            >
                {children}
                {summaryContent ? (
                    <span className="ml-auto text-[13px] text-muted-foreground tabular-nums">
                        {summaryContent}
                    </span>
                ) : null}
            </form>
        );
    }

    if (isDesktopOrPrint || mobileInline) {
        return (
            <div
                data-slot="filter-toolbar"
                className={cn(
                    'border-b border-border bg-sunken px-4 py-3 print:hidden',
                    className,
                )}
            >
                <form
                    action={action}
                    method={method}
                    onSubmit={onSubmit}
                    role={ariaLabel ? 'search' : undefined}
                    aria-label={ariaLabel}
                    data-testid={formTestId}
                    className="flex flex-wrap items-center gap-2.5"
                >
                    {search ? (
                        <div className="max-w-[380px] min-w-[220px] flex-[1_1_260px]">
                            {search}
                        </div>
                    ) : null}
                    {filters}
                    {extraActions}
                    <Button
                        type="submit"
                        variant="outline"
                        size={isDesktopOrPrint ? 'sm' : 'lg'}
                    >
                        {applyLabel}
                        {applyScreenReaderSuffix ? (
                            <span className="sr-only">
                                {applyScreenReaderSuffix}
                            </span>
                        ) : null}
                    </Button>
                    {renderClearAction(isDesktopOrPrint ? 'sm' : 'lg')}
                    {summaryContent ? (
                        <span className="ml-auto text-[13px] text-muted-foreground tabular-nums">
                            {summaryContent}
                        </span>
                    ) : null}
                </form>
            </div>
        );
    }

    const hasSheetControls = Boolean(filters || mobileFilters || extraActions);

    return (
        <div
            data-slot="filter-toolbar"
            className={cn(
                'border-b border-border bg-sunken px-4 py-3 print:hidden',
                className,
            )}
        >
            <div className="flex flex-col gap-2.5">
                {hasSheetControls ? (
                    <div className="flex items-center gap-2">
                        {search ? (
                            <form
                                action={action}
                                method={method}
                                onSubmit={onSubmit}
                                role={ariaLabel ? 'search' : undefined}
                                aria-label={ariaLabel}
                                data-testid={formTestId}
                                className="min-w-0 flex-1"
                            >
                                {search}
                            </form>
                        ) : null}
                        <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                            <SheetTrigger asChild>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="lg"
                                    className="shrink-0"
                                >
                                    <ListFilter
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        Filters
                                        {activeFilterCount > 0
                                            ? ` (${activeFilterCount})`
                                            : ''}
                                    </span>
                                </Button>
                            </SheetTrigger>
                            <SheetContent
                                side="right"
                                className="flex h-full flex-col p-0"
                            >
                                <SheetHeader className="border-b border-border px-5 py-4 text-left">
                                    <SheetTitle className="text-[17px]/6 font-semibold">
                                        Filters
                                    </SheetTitle>
                                    <SheetDescription className="text-[13px] text-muted-foreground">
                                        Narrow results and apply your selected
                                        criteria.
                                    </SheetDescription>
                                </SheetHeader>
                                <form
                                    action={action}
                                    method={method}
                                    onSubmit={handleMobileSubmit}
                                    data-testid={
                                        !search ? formTestId : undefined
                                    }
                                    className="flex min-h-0 flex-1 flex-col"
                                >
                                    <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                                        {mobileFilters ?? filters}
                                        {extraActions}
                                    </div>
                                    <SheetFooter className="border-t border-border bg-sunken px-5 py-3">
                                        <Button
                                            type="submit"
                                            size="lg"
                                            className="w-full"
                                        >
                                            Apply filters
                                        </Button>
                                        {renderClearAction('lg', true)}
                                    </SheetFooter>
                                </form>
                            </SheetContent>
                        </Sheet>
                    </div>
                ) : (
                    <form
                        action={action}
                        method={method}
                        onSubmit={onSubmit}
                        role={ariaLabel ? 'search' : undefined}
                        aria-label={ariaLabel}
                        data-testid={formTestId}
                        className="flex items-center gap-2"
                    >
                        {search ? (
                            <div className="min-w-0 flex-1">{search}</div>
                        ) : null}
                        <Button
                            type="submit"
                            variant="outline"
                            size="lg"
                            className="shrink-0"
                        >
                            {applyLabel}
                            {applyScreenReaderSuffix ? (
                                <span className="sr-only">
                                    {applyScreenReaderSuffix}
                                </span>
                            ) : null}
                        </Button>
                        {renderClearAction('lg')}
                    </form>
                )}
                {summaryContent ? (
                    <p className="text-[13px] text-muted-foreground tabular-nums">
                        {summaryContent}
                    </p>
                ) : null}
            </div>
        </div>
    );
}
