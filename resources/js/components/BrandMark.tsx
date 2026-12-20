import { Orbit } from 'lucide-react';

export function BrandMark() {
    return (
        <div className="brand-mark" dir="ltr" aria-label="MAS Marketing OS">
            <span className="brand-icon"><Orbit size={24} strokeWidth={2.2} /></span>
            <span className="brand-name"><strong>MAS</strong><small>Marketing OS</small></span>
        </div>
    );
}
