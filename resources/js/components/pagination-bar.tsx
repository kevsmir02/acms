import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { PaginationMeta } from '@/types/member';

interface PaginationBarProps {
    pagination: PaginationMeta;
    ariaLabel: string;
}

export function PaginationBar({ pagination, ariaLabel }: PaginationBarProps) {
    if (pagination.lastPage <= 1) {
        return null;
    }

    const pageLinks =
        pagination.links.length > 2 ? pagination.links.slice(1, -1) : [];

    return (
        <nav
            aria-label={ariaLabel}
            className="flex flex-wrap items-center justify-between gap-3 border-t pt-4"
        >
            <p className="text-sm text-muted-foreground tabular-nums">
                Page {pagination.currentPage} of {pagination.lastPage}
            </p>
            <div className="flex flex-wrap items-center gap-1.5">
                {pagination.prevPageUrl ? (
                    <Button asChild variant="outline" size="sm">
                        <Link href={pagination.prevPageUrl} preserveScroll>
                            Previous
                        </Link>
                    </Button>
                ) : (
                    <Button type="button" variant="outline" size="sm" disabled>
                        Previous
                    </Button>
                )}

                {pageLinks.map((link, index) =>
                    link.url === null ? (
                        <span
                            key={`ellipsis-${index}`}
                            aria-hidden="true"
                            className="px-2 text-sm text-muted-foreground"
                        >
                            …
                        </span>
                    ) : (
                        <Button
                            key={link.label}
                            asChild
                            variant={link.active ? 'default' : 'outline'}
                            size="sm"
                            className="tabular-nums"
                        >
                            <Link
                                href={link.url}
                                aria-current={link.active ? 'page' : undefined}
                                aria-label={`Page ${link.label}`}
                                preserveScroll
                            >
                                {link.label}
                            </Link>
                        </Button>
                    ),
                )}

                {pagination.nextPageUrl ? (
                    <Button asChild variant="outline" size="sm">
                        <Link href={pagination.nextPageUrl} preserveScroll>
                            Next
                        </Link>
                    </Button>
                ) : (
                    <Button type="button" variant="outline" size="sm" disabled>
                        Next
                    </Button>
                )}
            </div>
        </nav>
    );
}
