import { Button } from '@/components/ui/button';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';

export default function ErrorPage({ status }: { status: number }) {
    const page = usePage<SharedData>();
    const { auth } = page.props;
    const [title, description] =
        status === 403 && page.url.split('?')[0].startsWith('/platform')
            ? [
                  'Platform access required',
                  'Ask the installation operator to review platform access through the server CLI. Company ownership does not grant this access.',
              ]
            : ((
                  {
                      403: [
                          'Access restricted',
                          'Ask a company Owner for access. For an invitation, sign in with the email address that received it.',
                      ],
                      404: ['Page not found', 'This page or record is unavailable in your current workspace.'],
                      410: [
                          'Invitation unavailable',
                          'This invitation has expired, been revoked or already been accepted. Ask a company administrator for a new invitation.',
                      ],
                      429: ['Please slow down', 'Too many requests were made. Wait a moment before trying again.'],
                      500: ['Something went wrong', 'Your request could not be completed. Please try again shortly.'],
                      503: ['Temporarily unavailable', 'The application is temporarily unavailable. Please try again shortly.'],
                  } as Record<number, string[]>
              )[status] ?? ['Request unavailable', 'Please return to your workspace and try again.']);
    return (
        <main className="flex min-h-screen items-center justify-center p-6">
            <Head title={title} />
            <div className="bg-card grid max-w-md gap-5 rounded-xl border p-8 shadow-sm">
                <ShieldAlert className="text-primary size-10" />
                <p className="text-muted-foreground text-xs font-semibold">{status}</p>
                <h1 className="text-2xl font-bold">{title}</h1>
                <p className="text-muted-foreground text-sm leading-relaxed">{description}</p>
                <div className="flex flex-wrap gap-3">
                    <Button asChild>
                        <Link href={route(auth?.user ? 'dashboard' : 'login')}>{auth?.user ? 'Return to overview' : 'Sign in'}</Link>
                    </Button>
                    {auth?.user && (
                        <Link href={route('logout')} method="post" as="button" className="text-primary text-sm">
                            Sign out
                        </Link>
                    )}
                </div>
            </div>
        </main>
    );
}
