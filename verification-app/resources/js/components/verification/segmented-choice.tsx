import { cn } from '@/lib/utils';
import type { Option } from '@/types/verification';

/**
 * A row of buttons for choosing one value, such as the status or form type.
 * Works as a radio group for keyboard and screen-reader users.
 */
export function SegmentedChoice({
    label,
    options,
    value,
    onChange,
    disabledValues = [],
    disabled = false,
    id,
}: {
    label: string;
    options: Option[];
    value: string;
    onChange: (value: string) => void;
    disabledValues?: string[];
    disabled?: boolean;
    id?: string;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={label}
            id={id}
            className="inline-flex flex-wrap gap-1 rounded-xl border border-border bg-secondary/60 p-1"
        >
            {options.map((option) => {
                const selected = option.value === value;
                const off = disabled || disabledValues.includes(option.value);

                return (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        disabled={off}
                        onClick={() => onChange(option.value)}
                        className={cn(
                            'min-h-10 rounded-lg px-4 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50',
                            selected
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-foreground hover:bg-card',
                        )}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
