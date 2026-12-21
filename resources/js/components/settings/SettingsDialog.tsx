import { LinkedInSettings, type LinkedInStatus } from './LinkedInSettings';
import { Brain, KeyRound, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { BrandProfile, ProviderSettings as ProviderProfile } from '../../types/settings';
import { BrandSettings } from './BrandSettings';
import { ProviderSettings } from './ProviderSettings';

interface SettingsDialogProps {
    linkedin?: LinkedInStatus;
    brand: BrandProfile;
    provider: ProviderProfile;
    onClose: () => void;
}

export function SettingsDialog({ brand, provider, linkedin, onClose }: SettingsDialogProps) {
    const dialog = useRef<HTMLDialogElement>(null);
    const [tab, setTab] = useState<'brand' | 'provider' | 'linkedin'>('brand');
    useEffect(() => {
        const element = dialog.current;
        element?.showModal();
        return () => { if (element?.open) element.close(); };
    }, []);

    return (
        <dialog ref={dialog} className="settings-dialog" aria-labelledby="settings-title" dir="rtl"
            onCancel={(event) => { event.preventDefault(); onClose(); }}
            onClick={(event) => { if (event.target === event.currentTarget) onClose(); }}>
            <div className="settings-shell">
                <header className="settings-header">
                    <h2 id="settings-title">إعدادات الوكالة</h2>
                    <button className="icon-button" type="button" onClick={onClose} aria-label="إغلاق إعدادات الوكالة"><X size={22} /></button>
                </header>
                <nav className="settings-tabs" aria-label="أقسام الإعدادات">
                    <button type="button" className={tab === 'brand' ? 'active' : ''} aria-pressed={tab === 'brand'} onClick={() => setTab('brand')}>
                        <Brain size={18} aria-hidden="true" /> ذاكرة العلامة
                    </button>
                    <button type="button" className={tab === 'provider' ? 'active' : ''} aria-pressed={tab === 'provider'} onClick={() => setTab('provider')}>
                        <KeyRound size={18} aria-hidden="true" /> مزوّد الذكاء الاصطناعي
                    </button>
                    <button type="button" className={tab === 'linkedin' ? 'active' : ''} aria-pressed={tab === 'linkedin'} onClick={() => setTab('linkedin')}>LinkedIn</button>
                </nav>
                <div className="settings-body">
                    {tab === 'linkedin' ? <LinkedInSettings account={linkedin} /> : tab === 'brand' ? <BrandSettings brand={brand} /> : <ProviderSettings settings={provider} />}
                </div>
            </div>
        </dialog>
    );
}
