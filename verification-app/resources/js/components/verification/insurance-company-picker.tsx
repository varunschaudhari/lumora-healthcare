import { Check, ChevronsUpDown } from 'lucide-react';
import { useId, useMemo, useState } from 'react';
import { cn } from '@/lib/utils';
import type { InsuranceCompanyOption } from '@/types/verification';

/**
 * Type part of an insurance company's name, or one of its other names
 * (aliases), then choose it from the list.
 */
export function InsuranceCompanyPicker({
    id,
    companies,
    value,
    onChange,
    invalid = false,
}: {
    id: string;
    companies: InsuranceCompanyOption[];
    value: string | null;
    onChange: (company: InsuranceCompanyOption | null) => void;
    invalid?: boolean;
}) {
    const listId = useId();
    const selected = companies.find((company) => company.id === value) ?? null;
    const [query, setQuery] = useState(selected?.name ?? '');
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);

    const results = useMemo(() => {
        const term = query.trim().toLowerCase();

        if (term === '' || (selected && query === selected.name)) {
            return companies;
        }

        return companies.filter(
            (company) =>
                company.name.toLowerCase().includes(term) ||
                company.aliases.some((alias) =>
                    alias.toLowerCase().includes(term),
                ),
        );
    }, [companies, query, selected]);

    const choose = (company: InsuranceCompanyOption) => {
        onChange(company);
        setQuery(company.name);
        setOpen(false);
    };

    const onKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setOpen(true);
            setActive((index) => Math.min(index + 1, results.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Enter' && open && results[active]) {
            event.preventDefault();
            choose(results[active]);
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    const matchedAlias = (company: InsuranceCompanyOption) => {
        const term = query.trim().toLowerCase();

        if (term === '' || company.name.toLowerCase().includes(term)) {
            return null;
        }

        return company.aliases.find((alias) =>
            alias.toLowerCase().includes(term),
        );
    };

    return (
        <div className="relative">
            <input
                id={id}
                role="combobox"
                aria-expanded={open}
                aria-controls={listId}
                aria-autocomplete="list"
                aria-invalid={invalid || undefined}
                aria-activedescendant={
                    open && results[active]
                        ? `${listId}-${results[active].id}`
                        : undefined
                }
                autoComplete="off"
                value={query}
                placeholder="Type to search insurance companies"
                onChange={(event) => {
                    setQuery(event.target.value);
                    setActive(0);
                    setOpen(true);
                    if (selected && event.target.value !== selected.name) {
                        onChange(null);
                    }
                }}
                onFocus={() => setOpen(true)}
                onBlur={() => setOpen(false)}
                onKeyDown={onKeyDown}
                className={cn(
                    'flex h-11 w-full rounded-md border border-input bg-transparent py-1 pr-9 pl-3 text-base shadow-xs outline-none placeholder:text-muted-foreground md:text-sm',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    'aria-invalid:border-destructive',
                )}
            />
            <ChevronsUpDown
                className="pointer-events-none absolute top-3.5 right-3 size-4 text-muted-foreground"
                aria-hidden="true"
            />
            {open && (
                <ul
                    id={listId}
                    role="listbox"
                    className="absolute z-30 mt-1 max-h-72 w-full overflow-auto rounded-lg border border-border bg-popover p-1 shadow-lg"
                >
                    {results.length === 0 && (
                        <li className="px-3 py-2 text-sm text-muted-foreground">
                            No insurance company matches. An admin can add it in
                            Settings.
                        </li>
                    )}
                    {results.map((company, index) => {
                        const alias = matchedAlias(company);

                        return (
                            <li
                                key={company.id}
                                id={`${listId}-${company.id}`}
                                role="option"
                                aria-selected={company.id === value}
                                // Keep focus in the input so the list doesn't close before the click lands.
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => choose(company)}
                                onMouseEnter={() => setActive(index)}
                                className={cn(
                                    'flex min-h-10 cursor-pointer items-center justify-between gap-2 rounded-md px-3 py-2 text-sm',
                                    index === active && 'bg-secondary',
                                )}
                            >
                                <span>
                                    <span className="font-semibold">
                                        {company.name}
                                    </span>
                                    {alias && (
                                        <span className="ml-1 text-muted-foreground">
                                            (also known as {alias})
                                        </span>
                                    )}
                                    {!company.isActive && (
                                        <span className="ml-1 text-muted-foreground">
                                            (inactive)
                                        </span>
                                    )}
                                </span>
                                {company.id === value && (
                                    <Check
                                        className="size-4 text-[#14625F]"
                                        aria-hidden="true"
                                    />
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
