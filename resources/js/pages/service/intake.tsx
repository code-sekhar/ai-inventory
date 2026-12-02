import { Errors } from '@/components/inventory-ui';
import { SaleLookup, salesJson } from '@/components/sales-ui';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageHeading } from '@/components/workspace-ui';
import AppLayout from '@/layouts/app-layout';
import { JobOptions } from '@/types/service';
import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
export default function Intake({ options }: { options: JobOptions }) {
    const f = useForm({
        request_key: crypto.randomUUID(),
        customer_id: '',
        location_id: String(options.locations[0]?.id ?? ''),
        device_id: '',
        device_type: '',
        brand: '',
        model: '',
        serial: '',
        complaint: '',
        condition: '',
        accessories: '',
        customer_supplied_parts: '',
        expected_date: '',
        acknowledgement: '',
    });
    const [devices, setDevices] = useState<{ id: number; device_type: string; brand: string; model: string; serial: string | null }[]>([]);
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(false);
    const field = (name: keyof typeof f.data, label: string, area = false) => (
        <Field key={name} name={name} label={label} error={f.errors[name]}>
            {area ? (
                <textarea
                    id={name}
                    className="bg-card min-h-24 w-full rounded border p-3 text-sm"
                    value={f.data[name]}
                    onChange={(e) => f.setData(name, e.target.value)}
                />
            ) : (
                <Input
                    id={name}
                    type={name === 'expected_date' ? 'date' : 'text'}
                    value={f.data[name]}
                    onChange={(e) => f.setData(name, e.target.value)}
                />
            )}
        </Field>
    );
    return (
        <AppLayout breadcrumbs={[{ title: 'Service jobs', href: route('service.index') }]}>
            <Head title="Receive device" />
            <div className="grid gap-5 p-4 md:p-7">
                <PageHeading
                    eyebrow="Service intake"
                    title="Receive customer device"
                    description="Devices belong to the customer, separate from shop inventory. Do not enter passwords, PINs or unlock codes."
                />
                <form
                    className="bg-card grid max-w-4xl gap-5 rounded-xl border p-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        f.post(route('service.store'));
                    }}
                >
                    <Errors errors={f.errors} />
                    <Field name="customer_id" label="Named customer (required)" error={f.errors.customer_id}>
                        <SaleLookup
                            emptyLabel="Select a named customer"
                            resource="customers"
                            value={f.data.customer_id}
                            onSelect={(c) => {
                                f.setData('customer_id', String(c?.id ?? ''));
                                f.setData('device_id', '');
                                setDevices([]);
                            }}
                        />
                    </Field>
                    <Field name="location_id" label="Intake branch / stock location" error={f.errors.location_id}>
                        <select
                            id="location_id"
                            className="bg-card rounded border p-2"
                            value={f.data.location_id}
                            onChange={(e) => f.setData('location_id', e.target.value)}
                        >
                            <option value="">Select location</option>
                            {options.locations.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={!f.data.customer_id || loading}
                            onClick={async () => {
                                setLoading(true);
                                setError('');
                                try {
                                    const r = await salesJson(route('service.devices', { customer_id: f.data.customer_id }));
                                    setDevices(r.data);
                                } catch (e) {
                                    setError(String(e));
                                } finally {
                                    setLoading(false);
                                }
                            }}
                        >
                            {loading ? 'Loading devices…' : 'Find customer devices'}
                        </Button>
                        <select
                            aria-label="Existing customer device"
                            className="bg-card max-w-full rounded border p-2"
                            value={f.data.device_id}
                            onChange={(e) => f.setData('device_id', e.target.value)}
                        >
                            <option value="">Record a new customer device</option>
                            {devices.map((d) => (
                                <option key={d.id} value={d.id}>
                                    {d.device_type} · {d.brand} {d.model} · {d.serial ?? 'No serial'}
                                </option>
                            ))}
                        </select>
                    </div>
                    {error && (
                        <p role="alert" className="text-destructive text-sm">
                            {error}
                        </p>
                    )}
                    {!f.data.device_id && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field('device_type', 'Device type')}
                            {field('brand', 'Device brand')}
                            {field('model', 'Device model')}
                            {field('serial', 'Serial / IMEI (optional)')}
                        </div>
                    )}
                    {field('complaint', 'Complaint', true)}
                    {field('condition', 'Physical condition', true)}
                    {field('accessories', 'Received accessories')}
                    {field('customer_supplied_parts', 'Customer-supplied parts (never shop stock)', true)}
                    {field('expected_date', 'Expected delivery date')}
                    {field('acknowledgement', 'Customer acknowledgement name (staff-recorded)')}
                    <p className="text-muted-foreground text-xs">
                        Private intake photos can be attached from the job detail after intake is saved. This record is not an electronic customer
                        signature.
                    </p>
                    <Button className="w-fit" disabled={f.processing}>
                        {f.processing ? 'Recording…' : 'Record intake'}
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
