import { Check } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface ChoiceCardProps {
    type: 'checkbox' | 'radio';
    id?: string;
    name?: string;
    value?: string;
    checked: boolean;
    disabled?: boolean;
    strikethrough?: boolean;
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
                'flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border border-border-strong bg-card p-3 text-left transition-[color,background-color,border-color,box-shadow] duration-[120ms] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-ring',
                !disabled && !checked && 'hover:bg-sunken',
                checked &&
                    'border-primary bg-accent shadow-[inset_0_0_0_1px_var(--primary)]',
                disabled &&
                    'cursor-not-allowed border-dashed border-border bg-card text-subtle-foreground',
                className,
            )}
        >
            <span className="relative inline-flex shrink-0 items-center justify-center">
                <input
                    id={id}
                    type={type}
                    name={name}
                    value={value}
                    checked={checked}
                    disabled={disabled}
                    aria-label={inputAriaLabel}
                    onChange={onChange}
                    className={cn(
                        'peer appearance-none border border-input bg-card transition-[color,background-color,border-color] duration-[120ms] focus-visible:outline-none disabled:cursor-not-allowed disabled:border-border disabled:bg-muted',
                        type === 'checkbox'
                            ? 'size-[18px] rounded-sm checked:border-primary checked:bg-primary max-sm:size-[22px]'
                            : 'size-[18px] rounded-full checked:border-primary max-sm:size-5',
                    )}
                />
                {type === 'checkbox' ? (
                    <Check
                        className="pointer-events-none absolute size-3 text-white opacity-0 transition-opacity duration-[120ms] peer-checked:opacity-100"
                        strokeWidth={3}
                        aria-hidden="true"
                    />
                ) : (
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute size-2 rounded-full bg-primary opacity-0 transition-opacity duration-[120ms] peer-checked:opacity-100 max-sm:size-2.5"
                    />
                )}
            </span>

            {avatar ? <div className="shrink-0">{avatar}</div> : null}

            <div className="min-w-0 flex-1">
                <div
                    className={cn(
                        'text-sm font-semibold text-foreground',
                        disabled && 'text-subtle-foreground',
                        strikethrough && 'line-through',
                    )}
                >
                    {title}
                </div>
                {meta ? (
                    <div className="text-xs/[18px] text-muted-foreground">
                        {meta}
                    </div>
                ) : null}
            </div>

            {trailing ? (
                <div className="shrink-0 text-right tabular-nums">
                    {trailing}
                </div>
            ) : null}
        </label>
    );
}
