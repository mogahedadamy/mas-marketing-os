import { LinkedInSettings, type LinkedInStatus } from './LinkedInSettings';
import { Brain, KeyRound, ShieldAlert, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { AgentModelRouteItem, BrandItem, PlatformAccountItem, PlatformOverview, ProviderConnectionItem } from '../../types/expansion';
import type { BrandProfile, ProviderSettings as ProviderProfile } from '../../types/settings';
import { defaultSafetyStatus, type SafetyStatus, type SystemReadinessReport } from '../../types/publishing';
import { BrandSettings } from './BrandSettings';
import { ConnectionVaultSection } from './ConnectionVaultSection';
import { DelegationMatrixSection } from './DelegationMatrixSection';
import { MultiBrandSection } from './MultiBrandSection';
import { PlatformsCatalogSection } from './PlatformsCatalogSection';
import { ProviderSettings } from './ProviderSettings';
import { SafetySettings } from './SafetySettings';

interface SettingsDialogProps {
    linkedin?: LinkedInStatus;
    brand: BrandProfile;
    brands?: BrandItem[];
    platforms?: PlatformOverview[];
    platformAccounts?: PlatformAccountItem[];
    provider: ProviderProfile;
    providerConnections?: ProviderConnectionItem[];
    agentRoutes?: AgentModelRouteItem[];
    safety?: SafetyStatus;
    readiness?: SystemReadinessReport;
    onClose: () => void;
}

export function SettingsDialog({
    brand, brands = [], platforms = [], platformAccounts = [], provider, providerConnections = [], agentRoutes = [], linkedin, safety = defaultSafetyStatus, readiness, onClose,
}: SettingsDialogProps) {
    const dialog = useRef<HTMLDialogElement>(null);
    const [tab, setTab] = useState<'brand' | 'provider' | 'linkedin' | 'safety'>('brand');
    const [providerSubTab, setProviderSubTab] = useState<'primary' | 'delegation'>('primary');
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
                    <button type="button" className={tab === 'safety' ? 'active' : ''} aria-pressed={tab === 'safety'} onClick={() => setTab('safety')}>
                        <ShieldAlert size={18} aria-hidden="true" /> الأمان والنشر
                    </button>
                </nav>
                <div className="settings-body">
                    {tab === 'linkedin' ? (
                        <div className="settings-form">
                            <LinkedInSettings account={linkedin} />
                            <PlatformsCatalogSection platforms={platforms} accounts={platformAccounts} brands={brands} />
                        </div>
                    ) : tab === 'safety' ? (
                        <SafetySettings safety={safety} readiness={readiness} />
                    ) : tab === 'brand' ? (
                        <div className="settings-form">
                            <BrandSettings brand={brand} />
                            <MultiBrandSection brands={brands} />
                        </div>
                    ) : (
                        <div className="settings-form">
                            <div className="provider-subtabs" role="tablist" aria-label="وضع إعدادات الذكاء الاصطناعي">
                                <button type="button" role="tab" aria-selected={providerSubTab === 'primary'}
                                    className={`subtab-btn ${providerSubTab === 'primary' ? 'active' : ''}`}
                                    onClick={() => setProviderSubTab('primary')}>
                                    الإعداد الرئيسي والميزانية
                                </button>
                                <button type="button" role="tab" aria-selected={providerSubTab === 'delegation'}
                                    className={`subtab-btn ${providerSubTab === 'delegation' ? 'active' : ''}`}
                                    onClick={() => setProviderSubTab('delegation')}>
                                    خزنة المفاتيح وتوزيع المودلات (Delegation)
                                </button>
                            </div>
                            {providerSubTab === 'primary' ? (
                                <ProviderSettings settings={provider} />
                            ) : (
                                <>
                                    <ConnectionVaultSection connections={providerConnections} />
                                    <DelegationMatrixSection routes={agentRoutes} connections={providerConnections} />
                                </>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </dialog>
    );
}
