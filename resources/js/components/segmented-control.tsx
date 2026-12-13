import { cn } from '@/lib/utils';

export interface SegmentedControlOption<T extends string = string> {
    value: T;
    label: string;
}

interface SegmentedControlProps<T extends string = string> {
    ariaLabel: string;
    value: T;
    options: SegmentedControlOption<T>[];
    onChange: (value: T) => void;
    className?: string;
}

export function SegmentedControl<T extends string = string>({
    ariaLabel,
    value,
    options,
    onChange,
    className,
}: SegmentedControlProps<T>) {
    return (
        <div
            role="group"
            aria-label={ariaLabel}
            className={cn(
                'inline-flex items-center gap-0.5 rounded-lg bg-muted p-[3px]',
                className,
            )}
        >
            {options.map((option) => {
                const pressed = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={pressed}
                        onClick={() => onChange(option.value)}
                        className={cn(
                            'min-h-11 rounded-md px-3 py-[5px] text-[13px] transition-[color,background-color,box-shadow] duration-[120ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:min-h-0',
                            pressed
                                ? 'bg-card font-medium text-foreground shadow-e1'
                                : 'text-ink-2 hover:text-foreground',
                        )}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
