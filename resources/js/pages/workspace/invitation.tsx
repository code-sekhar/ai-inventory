import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { MailCheck } from 'lucide-react';
export default function Invitation({ companyName, token, email }: { companyName: string; token: string; email: string }) {
    const form = useForm({});
    return (
        <AppLayout>
            <Head title="Join your team" />
            <div className="bg-card mx-auto my-14 grid w-full max-w-lg gap-5 rounded-xl border p-8">
                <MailCheck className="text-primary size-10" />
                <h1 className="text-2xl font-bold">Join {companyName}</h1>
                <p className="text-muted-foreground text-sm">
                    Accept the invitation for {email}. Your company roles and branch access will be assigned when you join.
                </p>
                {Object.entries(form.errors).map(([key, message]) => (
                    <p role="alert" className="text-destructive text-sm" key={key}>
                        {message as string}
                    </p>
                ))}
                <Button disabled={form.processing} onClick={() => form.post(route('invitations.accept', token))}>
                    {form.processing ? 'Joining…' : 'Accept invitation'}
                </Button>
            </div>
        </AppLayout>
    );
}
