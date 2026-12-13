import { cn } from 'cn';
import { Check, ChevronsUpDown, Search, X } from 'lucide-react';
import {
    type KeyboardEvent,
    useEffect,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

export interface MemberComboboxOption {
    id: string;
    fullName: string;
    pmaNumber: string | null;
    prcNumber?: string | null;
    membershipClassification: string;
    standing?: string;
}

interface MemberComboboxProps {
    id: string;
    name?: string;
    options: MemberComboboxOption[];
    value: string;
    onValueChange: (value: string) => void;
    placeholder?: string;
    searchPlaceholder?: string;
    emptyMessage?: string;
    allowClear?: boolean;
    disabled?: boolean;
    ariaInvalid?: boolean;
    ariaDescribedBy?: string;
    ariaLabelledBy?: string;
    modal?: boolean;
}

export function MemberCombobox({
    id,
    name,
    options,
    value,
    onValueChange,
    placeholder = 'Select a member…',
    searchPlaceholder = 'Search by name, PMA number, or PRC number…',
    emptyMessage = 'No matching members found.',
    allowClear = false,
    disabled = false,
    ariaInvalid = false,
    ariaDescribedBy,
    ariaLabelledBy,
    modal = false,
}: MemberComboboxProps) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [highlightedIndex, setHighlightedIndex] = useState(0);

    const searchInputRef = useRef<HTMLInputElement | null>(null);
    const triggerRef = useRef<HTMLButtonElement | null>(null);
    const listboxRef = useRef<HTMLDivElement | null>(null);
    const shouldScrollActiveRef = useRef(false);
    const listboxId = useId();

    const selectedOption = useMemo(
        () => options.find((option) => option.id === value) ?? null,
        [options, value],
    );

    const filteredOptions = useMemo(() => {
        const normalized = query.trim().toLowerCase();

        if (normalized === '') {
            return options;
        }

        return options.filter((option) => {
            const haystack = [
                option.fullName,
                option.pmaNumber ?? '',
                option.prcNumber ?? '',
                option.membershipClassification,
            ]
                .join(' ')
                .toLowerCase();

            return haystack.includes(normalized);
        });
    }, [options, query]);

    useEffect(() => {
        if (!open) {
            setQuery('');
            setHighlightedIndex(0);

            return;
        }

        const selectedIndex = filteredOptions.findIndex(
            (option) => option.id === value,
        );
        shouldScrollActiveRef.current = true;
        setHighlightedIndex(selectedIndex >= 0 ? selectedIndex : 0);

        const frame = window.requestAnimationFrame(() => {
            searchInputRef.current?.focus();
        });

        return () => window.cancelAnimationFrame(frame);
    }, [open, value, filteredOptions.length]);

    useEffect(() => {
        if (highlightedIndex >= filteredOptions.length) {
            setHighlightedIndex(
                filteredOptions.length > 0 ? filteredOptions.length - 1 : 0,
            );
        }
    }, [filteredOptions.length, highlightedIndex]);

    const activeOption = filteredOptions[highlightedIndex] ?? null;

    useLayoutEffect(() => {
        if (!open || activeOption === null || !shouldScrollActiveRef.current) {
            return;
        }

        const scrollActiveIntoView = (): boolean => {
            const listbox = listboxRef.current;
            const optionElement = document.getElementById(
                `${listboxId}-option-${activeOption.id}`,
            );

            if (listbox === null || optionElement === null) {
                return false;
            }

            const optionTop = optionElement.offsetTop;
            const optionBottom = optionTop + optionElement.offsetHeight;

            if (optionTop < listbox.scrollTop) {
                listbox.scrollTop = optionTop;
            } else if (
                optionBottom >
                listbox.scrollTop + listbox.clientHeight
            ) {
                listbox.scrollTop = optionBottom - listbox.clientHeight;
            }

            shouldScrollActiveRef.current = false;

            return true;
        };

        if (scrollActiveIntoView()) {
            return;
        }

        const frame = window.requestAnimationFrame(() => {
            scrollActiveIntoView();
        });

        return () => window.cancelAnimationFrame(frame);
    }, [open, highlightedIndex, activeOption, listboxId]);

    const selectOption = (optionId: string) => {
        onValueChange(optionId);
        setOpen(false);
        window.requestAnimationFrame(() => {
            triggerRef.current?.focus();
        });
    };

    const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            if (filteredOptions.length > 0) {
                shouldScrollActiveRef.current = true;
                setHighlightedIndex((previous) =>
                    previous + 1 >= filteredOptions.length ? 0 : previous + 1,
                );
            }
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            if (filteredOptions.length > 0) {
                shouldScrollActiveRef.current = true;
                setHighlightedIndex((previous) =>
                    previous - 1 < 0
                        ? filteredOptions.length - 1
                        : previous - 1,
                );
            }
        } else if (event.key === 'Enter') {
            event.preventDefault();
            const active = filteredOptions[highlightedIndex];

            if (active) {
                selectOption(active.id);
            }
        } else if (event.key === 'Home' && filteredOptions.length > 0) {
            event.preventDefault();
            shouldScrollActiveRef.current = true;
            setHighlightedIndex(0);
        } else if (event.key === 'End' && filteredOptions.length > 0) {
            event.preventDefault();
            shouldScrollActiveRef.current = true;
            setHighlightedIndex(filteredOptions.length - 1);
        }
    };

    const trimmedQuery = query.trim();

    return (
        <div className="relative">
            {name ? <input type="hidden" name={name} value={value} /> : null}
            <Popover open={open} onOpenChange={setOpen} modal={modal}>
                <div className="flex items-center gap-1.5">
                    <PopoverTrigger asChild>
                        <Button
                            ref={triggerRef}
                            id={id}
                            type="button"
                            variant="outline"
                            role="combobox"
                            aria-expanded={open}
                            aria-controls={listboxId}
                            aria-haspopup="listbox"
                            aria-invalid={ariaInvalid}
                            aria-describedby={ariaDescribedBy}
                            aria-labelledby={ariaLabelledBy}
                            disabled={disabled}
                            className={cn(
                                'h-auto min-h-11 min-w-0 flex-1 shrink justify-between border-input bg-card px-3 py-2 text-left font-normal shadow-none hover:bg-card sm:min-h-9',
                                !selectedOption && 'text-subtle-foreground',
                                ariaInvalid &&
                                    'border-status-danger-solid shadow-[inset_0_0_0_1px_var(--status-danger-solid)]',
                            )}
                        >
                            <span className="min-w-0 flex-1 truncate">
                                {selectedOption ? (
                                    <span className="flex flex-wrap items-center gap-x-1.5">
                                        <span className="font-medium text-foreground">
                                            {selectedOption.fullName}
                                        </span>
                                        <span className="text-xs text-muted-foreground">
                                            (
                                            {
                                                selectedOption.membershipClassification
                                            }
                                            )
                                        </span>
                                        {selectedOption.pmaNumber ? (
                                            <span
                                                data-identifier=""
                                                translate="no"
                                                className="text-xs text-muted-foreground tabular-nums"
                                            >
                                                · {selectedOption.pmaNumber}
                                            </span>
                                        ) : null}
                                    </span>
                                ) : (
                                    placeholder
                                )}
                            </span>
                            <ChevronsUpDown
                                className="ml-2 size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </Button>
                    </PopoverTrigger>
                    {allowClear && selectedOption && !disabled ? (
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            aria-label="Clear selected member"
                            onClick={() => onValueChange('')}
                            className="shrink-0"
                        >
                            <X className="size-4" aria-hidden="true" />
                        </Button>
                    ) : null}
                </div>

                <PopoverContent
                    align="start"
                    onOpenAutoFocus={(event) => {
                        event.preventDefault();
                        searchInputRef.current?.focus();
                    }}
                    className="w-[var(--radix-popover-trigger-width)] rounded-lg border-border bg-popover p-0 shadow-e2"
                >
                    <div className="flex items-center border-b border-border px-3 py-2 focus-within:ring-2 focus-within:ring-ring focus-within:ring-inset">
                        <Search
                            className="mr-2 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <input
                            ref={searchInputRef}
                            type="search"
                            value={query}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                shouldScrollActiveRef.current = true;
                                setHighlightedIndex(0);
                            }}
                            onKeyDown={handleSearchKeyDown}
                            placeholder={searchPlaceholder}
                            aria-label={searchPlaceholder}
                            aria-controls={listboxId}
                            aria-activedescendant={
                                activeOption
                                    ? `${listboxId}-option-${activeOption.id}`
                                    : undefined
                            }
                            className="w-full bg-transparent text-base text-foreground outline-none placeholder:text-subtle-foreground sm:text-sm"
                        />
                    </div>

                    <div
                        ref={listboxRef}
                        id={listboxId}
                        role="listbox"
                        aria-label="Matching members"
                        className="relative max-h-80 overflow-y-auto overscroll-contain p-1"
                    >
                        {filteredOptions.length === 0 ? (
                            <p className="px-2.5 py-4 text-center text-xs text-muted-foreground">
                                {trimmedQuery !== ''
                                    ? `No members match “${trimmedQuery}”.`
                                    : emptyMessage}
                            </p>
                        ) : (
                            filteredOptions.map((option, index) => {
                                const isSelected = option.id === value;
                                const isHighlighted =
                                    index === highlightedIndex;

                                return (
                                    <button
                                        key={option.id}
                                        id={`${listboxId}-option-${option.id}`}
                                        type="button"
                                        role="option"
                                        aria-selected={isSelected}
                                        onMouseEnter={() => {
                                            shouldScrollActiveRef.current = false;
                                            setHighlightedIndex(index);
                                        }}
                                        onClick={() => selectOption(option.id)}
                                        className={cn(
                                            'flex min-h-11 w-full items-center justify-between gap-3 rounded-sm px-2.5 py-2 text-left text-sm transition-[color,background-color] duration-[120ms] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring sm:min-h-9',
                                            isHighlighted
                                                ? 'bg-accent text-accent-foreground'
                                                : 'text-foreground hover:bg-sunken',
                                        )}
                                    >
                                        <span className="flex min-w-0 items-start gap-2">
                                            <Check
                                                className={cn(
                                                    'mt-0.5 size-4 shrink-0 text-primary',
                                                    isSelected
                                                        ? 'opacity-100'
                                                        : 'opacity-0',
                                                )}
                                                aria-hidden="true"
                                            />
                                            <span className="min-w-0">
                                                <span className="block truncate font-medium">
                                                    {option.fullName}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {
                                                        option.membershipClassification
                                                    }
                                                </span>
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-right text-xs text-muted-foreground">
                                            {option.pmaNumber ? (
                                                <span
                                                    data-identifier=""
                                                    translate="no"
                                                    className="block"
                                                >
                                                    {option.pmaNumber}
                                                </span>
                                            ) : (
                                                <span className="block">
                                                    Not assigned
                                                </span>
                                            )}
                                            {option.prcNumber ? (
                                                <span
                                                    data-identifier=""
                                                    translate="no"
                                                    className="block"
                                                >
                                                    PRC {option.prcNumber}
                                                </span>
                                            ) : null}
                                        </span>
                                    </button>
                                );
                            })
                        )}
                    </div>

                    <div className="border-t border-border px-2.5 pt-1.5 pb-1.5 text-xs text-muted-foreground tabular-nums">
                        {filteredOptions.length}{' '}
                        {filteredOptions.length === 1 ? 'match' : 'matches'} ·
                        ↑↓ to move · Enter to select
                    </div>
                </PopoverContent>
            </Popover>
        </div>
    );
}
