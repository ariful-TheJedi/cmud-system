import { AlertCircle, CheckCircle2, Info, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';

type StatusVariant = 'success' | 'warning' | 'error' | 'info';

type StatusMessageProps = {
    variant: StatusVariant;
    title?: string;
    children: ReactNode;
};

const styles: Record<StatusVariant, { container: string; icon: typeof CheckCircle2; role: 'status' | 'alert' }> = {
    success: { container: 'border-emerald-200 bg-emerald-50 text-emerald-800', icon: CheckCircle2, role: 'status' },
    warning: { container: 'border-amber-200 bg-amber-50 text-amber-900', icon: TriangleAlert, role: 'status' },
    error: { container: 'border-rose-200 bg-rose-50 text-rose-700', icon: AlertCircle, role: 'alert' },
    info: { container: 'border-sky-200 bg-sky-50 text-sky-800', icon: Info, role: 'status' },
};

/** Consistent, screen-reader friendly status feedback for Academy workflows. */
export default function StatusMessage({ variant, title, children }: StatusMessageProps) {
    const style = styles[variant];
    const Icon = style.icon;

    return <div role={style.role} aria-live={style.role === 'alert' ? 'assertive' : 'polite'} className={`rounded-xl border px-4 py-3 text-sm ${style.container}`}>
        <div className="flex items-start gap-2.5">
            <Icon size={18} className="mt-0.5 shrink-0" aria-hidden="true" />
            <div className="min-w-0 flex-1">
                {title && <p className="font-semibold">{title}</p>}
                <div className={title ? 'mt-1' : ''}>{children}</div>
            </div>
        </div>
    </div>;
}
