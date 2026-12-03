import { Input } from '@/components/ui/input';
import { Eye, EyeOff } from 'lucide-react';
import { ComponentProps, useState } from 'react';

export function PasswordInput(props: ComponentProps<typeof Input>) {
    const [visible, setVisible] = useState(false);
    return (
        <div className="relative">
            <Input {...props} name={props.name ?? props.id} type={visible ? 'text' : 'password'} className={`pr-12 ${props.className ?? ''}`} />
            <button
                type="button"
                aria-label={`${visible ? 'Hide' : 'Show'} ${props.id === 'password_confirmation' ? 'confirmation password' : 'password'}`}
                aria-pressed={visible}
                aria-controls={props.id}
                disabled={props.disabled}
                onClick={() => setVisible(!visible)}
                className="text-muted-foreground hover:text-foreground focus-visible:ring-ring absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-md focus-visible:ring-2 focus-visible:outline-none"
            >
                {visible ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
            </button>
        </div>
    );
}
