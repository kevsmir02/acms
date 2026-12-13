import { Check } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export interface ChoiceCardProps {
    type: 'checkbox' | 'radio';
    id?: string;
    name?: string;
    value?: string;
    checked: boolean;
    disabled?: boolean;
    strikethrough?: boolean;
    dimWhenDisabled?: boolean;
    align?: 'center' | 'start';
    compact?: boolean;
    controlSize?: 'default' | 'lg';
    ariaInvalid?: boolean;
    ariaDescribedBy?: string;
    onChange: () => void;
    title: ReactNode;
    meta?: ReactNode;
    avatar?: ReactNode;
    trailing?: ReactNode;
    className?: string;
    inputAriaLabel?: string;
}

export function ChoiceCard({
    type,
    id,
    name,
    value,
    checked,
    disabled = false,
    strikethrough = false,
    dimWhenDisabled = false,
    align = 'center',
    compact = false,
    controlSize = 'default',
    ariaInvalid,
    ariaDescribedBy,
    onChange,
    title,
    meta,
    avatar,
    trailing,
    className,
    inputAriaLabel,
}: ChoiceCardProps) {
    return (
        <label
            htmlFor={id}
            className={cn(
                'flex cursor-pointer gap-3 rounded-lg border border-border-strong bg-card text-left transition-[color,background-color,border-color,box-shadow] duration-[120ms] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring',
                align === 'start' ? 'items-start' : 'items-center',
                compact
                    ? 'inline-flex min-h-11 gap-2.5 px-3 py-2 sm:min-h-9'
                    : 'min-h-14 w-full p-3',
                !disabled && !checked && 'hover:bg-sunken',
                checked &&
                    'border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]',
                disabled &&
                    (dimWhenDisabled
                        ? 'cursor-not-allowed border-border bg-muted text-subtle-foreground opacity-60'
                        : 'cursor-not-allowed border-dashed border-border bg-card text-subtle-foreground'),
                className,
            )}
        >
            <span
                className={cn(
                    'relative inline-flex shrink-0 items-center justify-center',
                    align === 'start' && 'mt-0.5',
                )}
            >
                <input
                    id={id}
                    type={type}
                    name={name}
                    value={value}
                    checked={checked}
                    disabled={disabled}
                    aria-label={inputAriaLabel}
                    aria-invalid={ariaInvalid}
                    aria-describedby={ariaDescribedBy}
                    onChange={onChange}
                    className={cn(
                        'peer appearance-none border border-input bg-card transition-[color,background-color,border-color] duration-[120ms] focus-visible:outline-none disabled:cursor-not-allowed disabled:border-border disabled:bg-muted',
                        type === 'checkbox'
                            ? controlSize === 'lg'
                                ? 'size-[22px] rounded-sm checked:border-primary checked:bg-primary'
                                : 'size-[18px] rounded-sm checked:border-primary checked:bg-primary max-sm:size-[22px]'
                            : controlSize === 'lg'
                              ? 'size-[22px] rounded-full checked:border-primary'
                              : 'size-[18px] rounded-full checked:border-primary max-sm:size-5',
                    )}
                />
                {type === 'checkbox' ? (
                    <Check
                        className={cn(
                            'pointer-events-none absolute text-white opacity-0 transition-opacity duration-[120ms] peer-checked:opacity-100',
                            controlSize === 'lg' ? 'size-3.5' : 'size-3',
                        )}
                        strokeWidth={3}
                        aria-hidden="true"
                    />
                ) : (
                    <span
                        aria-hidden="true"
                        className={cn(
                            'pointer-events-none absolute rounded-full bg-primary opacity-0 transition-opacity duration-[120ms] peer-checked:opacity-100',
                            controlSize === 'lg'
                                ? 'size-2.5'
                                : 'size-2 max-sm:size-2.5',
                        )}
                    />
                )}
            </span>

            {avatar ? <span className="shrink-0">{avatar}</span> : null}

            <span
                className={cn('block', compact ? 'min-w-0' : 'min-w-0 flex-1')}
            >
                <span
                    className={cn(
                        'block text-sm font-medium text-foreground',
                        !compact && 'font-semibold',
                        disabled && 'text-subtle-foreground',
                        strikethrough && 'line-through',
                    )}
                >
                    {title}
                </span>
                {meta ? (
                    <span className="block text-xs/[18px] text-muted-foreground">
                        {meta}
                    </span>
                ) : null}
            </span>

            {trailing ? (
                <span className="shrink-0 text-right text-sm font-semibold whitespace-nowrap text-foreground tabular-nums">
                    {trailing}
                </span>
            ) : null}
        </label>
    );
}
