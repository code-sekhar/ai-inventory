import { Package2 } from 'lucide-react';

export default function AppLogo() {
    return (
        <>
            <div className="bg-primary text-primary-foreground flex size-9 items-center justify-center rounded-lg">
                <Package2 className="size-6" />
            </div>
            <div className="grid flex-1 text-left">
                <span className="text-lg font-bold tracking-tight">
                    Circuit<span className="text-primary">POS</span>
                </span>
                <span className="text-muted-foreground text-[10px] tracking-widest uppercase">Your business, connected</span>
            </div>
        </>
    );
}
