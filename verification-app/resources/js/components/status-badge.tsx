import { cn } from '@/lib/utils';

const styles = {
    active: 'bg-[#E3F5EC] text-[#11734F]',
    invited: 'bg-[#FCEFD9] text-[#7A4E0B]',
    deactivated: 'bg-[#EEF1F0] text-[#3B5357]',
    inactive: 'bg-[#EEF1F0] text-[#3B5357]',
    warning: 'bg-[#FDE8E7] text-[#A52A1E]',
} as const;

/**
 * A status chip. The words always say the status, so colour is never the only signal.
 */
export function StatusBadge({
    tone,
    children,
    className,
}: {
    tone: keyof typeof styles;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold whitespace-nowrap',
                styles[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}
