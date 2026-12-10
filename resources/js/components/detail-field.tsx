interface DetailFieldProps {
    label: string;
    value: string | null;
    emptyText?: string;
}

export function DetailField({
    label,
    value,
    emptyText = 'Not provided',
}: DetailFieldProps) {
    return (
        <div className="space-y-1">
            <dt className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </dt>
            <dd className="text-sm font-medium break-words text-foreground">
                {value && value.trim() !== '' ? value : emptyText}
            </dd>
        </div>
    );
}
