import { Link } from '@inertiajs/react';
import { ListFilter } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { cn } from '@/lib/utils';

interface FilterToolbarProps {
    onSubmit?: (event: FormEvent<HTMLFormElement>) => void;
    action?: string;
    method?: 'get' | 'post';
    search?: ReactNode;
    filters?: ReactNode;
    mobileFilters?: ReactNode;
    activeFilterCount?: number;
    clearHref?: string;
    onClear?: () => void;
    applyLabel?: string;
    summary?: ReactNode;
    className?: string;
    children?: ReactNode;
}

export function FilterToolbar({
    onSubmit,
    action,
    method = 'get',
    search,
    filters,
    mobileFilters,
    activeFilterCount = 0,
    clearHref,
    onClear,
    applyLabel = 'Apply',
    summary,
    className,
    children,
}: FilterToolbarProps) {
    const [sheetOpen, setSheetOpen] = useState(false);

    function handleMobileSubmit(event: FormEvent<HTMLFormElement>) {
        onSubmit?.(event);
        setSheetOpen(false);
    }

    const hasClear = activeFilterCount > 0 && Boolean(clearHref || onClear);

    if (children) {
        return (
            <form
                action={action}
                method={method}
                onSubmit={onSubmit}
                className={cn(
                    'flex flex-wrap items-center gap-2.5 border-b border-border bg-sunken px-4 py-3',
                    className,
                )}
            >
                {children}
                {summary ? (
                    <span className="ml-auto text-[13px] text-muted-foreground tabular-nums">
                        {summary}
                    </span>
                ) : null}
            </form>
        );
    }

    return (
        <div
            data-slot="filter-toolbar"
            className={cn(
                'border-b border-border bg-sunken px-4 py-3',
                className,
            )}
        >
            <form
                action={action}
                method={method}
                onSubmit={onSubmit}
                className="hidden flex-wrap items-center gap-2.5 md:flex"
            >
                {search ? (
                    <div className="max-w-[380px] min-w-[220px] flex-[1_1_260px]">
                        {search}
                    </div>
                ) : null}
                {filters}
                <Button type="submit" variant="outline" size="sm">
                    {applyLabel}
                </Button>
                {hasClear ? (
                    clearHref ? (
                        <Button asChild variant="ghost" size="sm">
                            <Link href={clearHref}>Clear</Link>
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={onClear}
                        >
                            Clear
                        </Button>
                    )
                ) : null}
                {summary ? (
                    <span className="ml-auto text-[13px] text-muted-foreground tabular-nums">
                        {summary}
                    </span>
                ) : null}
            </form>

            <div className="flex flex-col gap-2.5 md:hidden">
                {filters || mobileFilters ? (
                    <div className="flex items-center gap-2">
                        {search ? (
                            <form
                                action={action}
                                method={method}
                                onSubmit={onSubmit}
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
                                    className="flex min-h-0 flex-1 flex-col"
                                >
                                    <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                                        {mobileFilters ?? filters}
                                    </div>
                                    <SheetFooter className="border-t border-border bg-sunken px-5 py-3">
                                        <Button
                                            type="submit"
                                            size="lg"
                                            className="w-full"
                                        >
                                            Apply filters
                                        </Button>
                                        {hasClear ? (
                                            clearHref ? (
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="lg"
                                                    className="w-full"
                                                    onClick={() =>
                                                        setSheetOpen(false)
                                                    }
                                                >
                                                    <Link href={clearHref}>
                                                        Clear
                                                    </Link>
                                                </Button>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="lg"
                                                    className="w-full"
                                                    onClick={() => {
                                                        onClear?.();
                                                        setSheetOpen(false);
                                                    }}
                                                >
                                                    Clear
                                                </Button>
                                            )
                                        ) : null}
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
                        </Button>
                    </form>
                )}
                {summary ? (
                    <p className="text-[13px] text-muted-foreground tabular-nums">
                        {summary}
                    </p>
                ) : null}
            </div>
        </div>
    );
}
