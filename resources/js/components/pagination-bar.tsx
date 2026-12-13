import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useIsDesktopOrPrint } from '@/hooks/use-is-desktop-or-print';
import type { PaginationMeta } from '@/types/member';

interface PaginationBarProps {
    pagination: PaginationMeta;
    ariaLabel: string;
}

export function PaginationBar({ pagination, ariaLabel }: PaginationBarProps) {
    const isDesktopOrPrint = useIsDesktopOrPrint(640);

    if (pagination.lastPage <= 1) {
        return null;
    }

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    return (
        <nav
            aria-label={ariaLabel}
            className="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-2.5"
        >
            {isDesktopOrPrint ? (
                <>
                    <p className="text-[13px] text-muted-foreground tabular-nums">
                        Page {pagination.currentPage} of {pagination.lastPage}
                    </p>

                    <div className="flex items-center gap-0.5">
                        {pagination.prevPageUrl ? (
                            <Link
                                href={pagination.prevPageUrl}
                                preserveScroll
                                aria-label="Previous page"
                                className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-[13px] text-ink-2 transition-[color,background-color] duration-[120ms] hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <ChevronLeft
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        ) : (
                            <span
                                aria-disabled="true"
                                aria-label="Previous page"
                                className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-[13px] text-subtle-foreground"
                            >
                                <ChevronLeft
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </span>
                        )}

                        {pageLinks.map((link, index) =>
                            link.url === null ? (
                                <span
                                    key={`ellipsis-${index}`}
                                    aria-hidden="true"
                                    className="inline-flex h-8 min-w-8 items-center justify-center px-1 text-[13px] text-muted-foreground"
                                >
                                    …
                                </span>
                            ) : (
                                <Link
                                    key={link.label}
                                    href={link.url}
                                    aria-current={
                                        link.active ? 'page' : undefined
                                    }
                                    aria-label={`Page ${link.label}`}
                                    preserveScroll
                                    className={
                                        link.active
                                            ? 'inline-flex h-8 min-w-8 items-center justify-center rounded-md bg-primary px-2 text-[13px] font-semibold text-primary-foreground tabular-nums focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring'
                                            : 'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-[13px] text-ink-2 tabular-nums transition-[color,background-color] duration-[120ms] hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring'
                                    }
                                >
                                    {link.label}
                                </Link>
                            ),
                        )}

                        {pagination.nextPageUrl ? (
                            <Link
                                href={pagination.nextPageUrl}
                                preserveScroll
                                aria-label="Next page"
                                className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-[13px] text-ink-2 transition-[color,background-color] duration-[120ms] hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                <ChevronRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        ) : (
                            <span
                                aria-disabled="true"
                                aria-label="Next page"
                                className="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-[13px] text-subtle-foreground"
                            >
                                <ChevronRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </span>
                        )}
                    </div>
                </>
            ) : (
                <div className="flex w-full items-center justify-between gap-2">
                    {pagination.prevPageUrl ? (
                        <Button asChild variant="outline" size="lg">
                            <Link href={pagination.prevPageUrl} preserveScroll>
                                <ChevronLeft
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Previous
                            </Link>
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            size="lg"
                            disabled
                        >
                            <ChevronLeft
                                className="size-4"
                                aria-hidden="true"
                            />
                            Previous
                        </Button>
                    )}

                    <p className="text-[13px] text-muted-foreground tabular-nums">
                        Page {pagination.currentPage} of {pagination.lastPage}
                    </p>

                    {pagination.nextPageUrl ? (
                        <Button asChild variant="outline" size="lg">
                            <Link href={pagination.nextPageUrl} preserveScroll>
                                Next
                                <ChevronRight
                                    className="size-4"
                                    aria-hidden="true"
                                />
                            </Link>
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            size="lg"
                            disabled
                        >
                            Next
                            <ChevronRight
                                className="size-4"
                                aria-hidden="true"
                            />
                        </Button>
                    )}
                </div>
            )}
        </nav>
    );
}
