import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    return (
        <AuthLayout
            title="Your shop, in one workspace"
            description="Manage stock, supplier purchases, counter sales and customer repairs with CircuitPOS."
        >
            <Head title="CircuitPOS" />
            <div className="grid gap-3">
                {auth.user ? (
                    <Button asChild>
                        <Link href={route('dashboard')}>Open your workspace</Link>
                    </Button>
                ) : (
                    <>
                        <Button asChild>
                            <Link href={route('login')}>Sign in</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('register')}>Create your account</Link>
                        </Button>
                    </>
                )}
                <p className="text-muted-foreground mt-4 text-sm leading-relaxed">
                    New here? Create your account, choose your company and follow the setup checklist. Start with retail, repairs, or both.
                </p>
            </div>
        </AuthLayout>
    );
}
