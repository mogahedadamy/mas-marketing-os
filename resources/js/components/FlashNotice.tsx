import { AlertCircle, CheckCircle2 } from 'lucide-react';
import type { SharedPageProps } from '../types/agency';

export function FlashNotice({ flash }: Pick<SharedPageProps, 'flash'>) {
    if (!flash?.success && !flash?.error) return null;
    return (
        <div className={`flash-notice ${flash.error ? 'is-error' : 'is-success'}`} role={flash.error ? 'alert' : 'status'}>
            {flash.error ? <AlertCircle size={17} /> : <CheckCircle2 size={17} />}
            <span>{flash.error ?? flash.success}</span>
        </div>
    );
}
