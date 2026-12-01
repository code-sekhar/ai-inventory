import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, useForm } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Search } from 'lucide-react';
import { ReactNode } from 'react';

export type PageRecords<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export type PlatformFilters = { search: string; sort: string };
export function RecordTable<T extends { id: number | string }>({
    records,
    columns,
    emptyMessage,
    search,
}: {
    records: PageRecords<T>;
    columns: { title: string; render: (row: T) => ReactNode }[];
    emptyMessage: string;
    search?: { url: string; filters: PlatformFilters; label: string };
}) {
    const form = useForm(search?.filters ?? { search: '', sort: 'newest' });
    return (
        <div className="bg-card min-w-0 overflow-hidden rounded-xl border shadow-sm">
            {search && (
                <form
                    className="flex flex-wrap items-center justify-between gap-3 border-b p-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.get(search.url, { preserveState: true, preserveScroll: true });
                    }}
                >
                    <div className="relative min-w-0 flex-1 sm:max-w-sm">
                        <Search className="text-muted-foreground absolute top-3 left-3 size-4" />
                        <Input
                            aria-label={search.label}
                            placeholder={search.label}
                            className="pl-9"
                            value={form.data.search}
                            maxLength={160}
                            onChange={(event) => form.setData('search', event.target.value)}
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        <select
                            className="bg-card h-9 rounded-md border px-2 text-xs"
                            aria-label="Sort records"
                            value={form.data.sort}
                            onChange={(event) => form.setData('sort', event.target.value)}
                        >
                            <option value="newest">Newest first</option>
                            <option value="oldest">Oldest first</option>
                        </select>
                        <Button type="submit" variant="outline" disabled={form.processing}>
                            {form.processing ? 'Searching…' : 'Search'}
                        </Button>
                    </div>
                </form>
            )}
            <div className="overflow-x-auto">
                <table className="w-full min-w-[620px] text-left text-sm">
                    <thead className="bg-muted/60 text-muted-foreground border-b text-xs">
                        <tr>
                            {columns.map((column) => (
                                <th scope="col" className="px-5 py-3 font-semibold" key={column.title}>
                                    {column.title}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {records.data.map((row) => (
                            <tr key={row.id} className="hover:bg-muted/40">
                                {columns.map((column) => (
                                    <td key={column.title} className="px-5 py-4">
                                        {column.render(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {!records.data.length && (
                <div className="grid gap-2 px-6 py-16 text-center">
                    <Search className="text-muted-foreground/50 mx-auto mb-2 size-7" />
                    <h2 className="font-semibold">{search?.filters.search ? 'No matching records' : 'Nothing here yet'}</h2>
                    <p className="text-muted-foreground text-sm">{search?.filters.search ? 'Change the search and try again.' : emptyMessage}</p>
                </div>
            )}
            <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-3 border-t px-5 py-4 text-xs">
                <span>{records.total ? `${records.from}–${records.to} of ${records.total} records` : '0 records'}</span>
                <div className="flex items-center gap-3">
                    {records.prev_page_url ? (
                        <Link className="rounded border p-2" aria-label="Previous page" href={records.prev_page_url} preserveScroll>
                            <ChevronLeft className="size-4" />
                        </Link>
                    ) : (
                        <ChevronLeft className="size-4 opacity-30" />
                    )}
                    <span>
                        Page {records.current_page} of {records.last_page}
                    </span>
                    {records.next_page_url ? (
                        <Link className="rounded border p-2" aria-label="Next page" href={records.next_page_url} preserveScroll>
                            <ChevronRight className="size-4" />
                        </Link>
                    ) : (
                        <ChevronRight className="size-4 opacity-30" />
                    )}
                </div>
            </div>
        </div>
    );
}
