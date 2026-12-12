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
import { cn } from 'cn';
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
                                'h-auto min-h-11 min-w-0 flex-1 shrink justify-between px-3 py-2 text-left font-normal sm:min-h-9',
                                !selectedOption && 'text-muted-foreground',
                                ariaInvalid &&
                                    'border-destructive focus-visible:outline-destructive',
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
                    className="w-[var(--radix-popover-trigger-width)] p-0"
                >
                    <div className="flex items-center border-b px-3 py-2">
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
                            className="w-full bg-transparent text-base outline-none placeholder:text-muted-foreground sm:text-sm"
                        />
                    </div>

                    <div
                        ref={listboxRef}
                        id={listboxId}
                        role="listbox"
                        aria-label="Matching members"
                        className="relative max-h-60 overflow-y-auto overscroll-contain p-1"
                    >
                        {filteredOptions.length === 0 ? (
                            <p className="px-3 py-4 text-center text-xs text-muted-foreground">
                                {emptyMessage}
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
                                            'flex min-h-11 w-full items-start gap-2 rounded-sm px-2.5 py-2 text-left text-sm transition-colors sm:min-h-9 sm:py-1.5',
                                            isHighlighted
                                                ? 'bg-accent text-accent-foreground'
                                                : 'text-foreground hover:bg-accent/60',
                                        )}
                                    >
                                        <Check
                                            className={cn(
                                                'mt-0.5 size-4 shrink-0',
                                                isSelected
                                                    ? 'opacity-100'
                                                    : 'opacity-0',
                                            )}
                                            aria-hidden="true"
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">
                                                {option.fullName}
                                            </span>
                                            <span className="flex flex-wrap items-center gap-x-2 text-xs text-muted-foreground">
                                                <span>
                                                    {
                                                        option.membershipClassification
                                                    }
                                                </span>
                                                {option.pmaNumber ? (
                                                    <span
                                                        translate="no"
                                                        className="tabular-nums"
                                                    >
                                                        PMA: {option.pmaNumber}
                                                    </span>
                                                ) : null}
                                                {option.prcNumber ? (
                                                    <span
                                                        translate="no"
                                                        className="tabular-nums"
                                                    >
                                                        PRC: {option.prcNumber}
                                                    </span>
                                                ) : null}
                                            </span>
                                        </span>
                                    </button>
                                );
                            })
                        )}
                    </div>
                </PopoverContent>
            </Popover>
        </div>
    );
}
