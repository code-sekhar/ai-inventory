import AppLogo from '@/components/app-logo';
import { Link } from '@inertiajs/react';
import { Boxes, ShoppingCart, Wrench } from 'lucide-react';

export default function AuthSimpleLayout({ children, title, description }: { children: React.ReactNode; title?: string; description?: string }) {
    return (
        <div className="bg-background grid min-h-svh lg:grid-cols-[1fr_1fr]">
            <aside
                className="relative hidden overflow-hidden bg-slate-950 p-12 text-white lg:flex lg:flex-col lg:justify-between xl:p-16"
                aria-label="About CircuitPOS"
            >
                <Link
                    href={route('home')}
                    className="flex w-fit items-center gap-3 rounded focus-visible:ring-2 focus-visible:ring-orange-400 [&_.text-muted-foreground]:text-slate-300"
                >
                    <AppLogo />
                </Link>
                <div className="relative z-10 my-12 max-w-lg">
                    <span className="text-xs font-semibold tracking-[.2em] text-orange-400 uppercase">Your business, connected</span>
                    <h2 className="mt-5 text-4xl leading-tight font-semibold tracking-tight xl:text-5xl">
                        Less searching.
                        <br />
                        More getting things done.
                    </h2>
                    <p className="mt-6 text-base leading-relaxed text-slate-300">
                        One workspace for your products, purchasing, sales and repairs. Start with the workflows your shop needs.
                    </p>
                    <div className="mt-10 grid gap-3">
                        {[
                            [Boxes, 'Know your stock', 'Track products, serials and stock history.'],
                            [ShoppingCart, 'Keep the counter moving', 'Sell, record payments and reconcile cash.'],
                            [Wrench, 'Follow every repair', 'From device intake to collection.'],
                        ].map(([Icon, label, copy]) => {
                            const I = Icon as typeof Boxes;
                            return (
                                <div key={String(label)} className="flex gap-4 rounded-xl border border-white/10 bg-white/5 p-4">
                                    <I className="mt-1 size-5 shrink-0 text-orange-400" />
                                    <div>
                                        <p className="font-medium">{String(label)}</p>
                                        <p className="mt-1 text-sm text-slate-300">{String(copy)}</p>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>
                <p className="relative z-10 text-xs text-slate-400">CircuitPOS · Inventory, sales & service</p>
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -top-24 -right-32 size-96 rounded-full border-[60px] border-orange-500/10"
                />
            </aside>
            <main className="flex min-w-0 flex-col items-center justify-center px-6 py-10 sm:px-10">
                <div className="w-full max-w-md">
                    <Link
                        href={route('home')}
                        className="mb-10 flex w-fit items-center gap-3 rounded focus-visible:ring-2 focus-visible:ring-orange-500 lg:hidden"
                    >
                        <AppLogo />
                    </Link>
                    <div className="mb-8">
                        <p className="text-primary mb-3 text-xs font-semibold tracking-widest uppercase">Welcome to CircuitPOS</p>
                        <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground mt-3 text-sm leading-relaxed">{description}</p>
                    </div>
                    {children}
                    <p className="text-muted-foreground mt-8 border-t pt-5 text-xs leading-relaxed">
                        Invited to a team? Use the email address from your invitation. Your invitation continues after sign-in.
                    </p>
                </div>
            </main>
        </div>
    );
}
