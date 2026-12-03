import { Input } from '@/components/ui/input';
import { Children, ComponentProps, isValidElement, ReactNode, useState } from 'react';

function optionText(node: ReactNode): string {
    return Children.toArray(node)
        .map((child) => (isValidElement<{ children?: ReactNode }>(child) ? optionText(child.props.children) : String(child)))
        .join(' ');
}

export function SearchableSelect({ children, ...props }: ComponentProps<'select'>) {
    const [search, setSearch] = useState('');
    const options = Children.toArray(children);
    const filtered = options.filter(
        (child) =>
            !isValidElement<{ value?: string | number; children?: ReactNode }>(child) ||
            child.props.value === '' ||
            String(child.props.value) === String(props.value) ||
            optionText(child.props.children).toLocaleLowerCase().includes(search.toLocaleLowerCase()),
    );
    return (
        <div className="grid min-w-0 gap-2">
            {options.length > 9 && (
                <Input
                    type="search"
                    aria-label={`Search ${props.id ?? 'choices'}`}
                    placeholder="Type to narrow choices…"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    disabled={props.disabled}
                />
            )}
            <select {...props}>{filtered}</select>
            {options.length > 9 && filtered.length <= 1 && (
                <p role="status" className="text-muted-foreground text-xs">
                    No matching choices. Try a shorter name or code.
                </p>
            )}
        </div>
    );
}
