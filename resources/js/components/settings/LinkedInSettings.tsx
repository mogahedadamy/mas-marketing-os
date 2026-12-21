import { useForm } from '@inertiajs/react';
import type { CapabilityStatus, LinkedInCapabilitiesMatrix } from '../../types/publishing';

export interface LinkedInStatus {
    configured: boolean;
    connected: boolean;
    expired: boolean;
    name: string | null;
    expires_at: string | null;
    capabilities?: LinkedInCapabilitiesMatrix;
}

const CAPABILITY_BADGES: Record<CapabilityStatus, { label: string; tone: string }> = {
    supported: { label: 'متاح', tone: 'success' },
    needs_permission: { label: 'يحتاج إذنًا', tone: 'warning' },
    manual_only: { label: 'يدوي فقط', tone: 'muted' },
    blocked: { label: 'محظور', tone: 'error' },
};

export function LinkedInSettings({ account }: { account?: LinkedInStatus }) {
    const form = useForm({});
    const error = (form.errors as Record<string, string>).linkedin;
    const saved = account?.connected || account?.expired || account?.expires_at;
    const unlink = () => {
        if (window.confirm('حذف بيانات الربط من الوكالة؟ ستبقى صلاحية التطبيق في LinkedIn إلى أن تلغيها هناك.')) {
            form.post('/linkedin/disconnect', { preserveScroll: true });
        }
    };

    return (
        <section className="settings-form" aria-label="حساب LinkedIn">
            <strong>{account?.expired ? 'انتهت صلاحية الربط' : account?.connected ? 'الحساب مرتبط' : 'الحساب غير مرتبط'}</strong>
            {account?.name && <bdi>{account.name}</bdi>}
            {account?.expires_at && <p>انتهاء الصلاحية حسب توقيت جهازك · <bdi>{new Date(account.expires_at).toLocaleString('ar')}</bdi></p>}
            <p className="settings-description">يتيح الربط تحديد حسابك الشخصي فقط. النشر والتعليقات وقراءة الإحصاءات غير مفعّلة.</p>
            {!account?.configured ? <p role="status">يلزم إعداد تطبيق LinkedIn على الخادم أولًا.</p> :
                !account.connected && <button className="button" disabled={form.processing} type="button"
                    onClick={() => form.post('/linkedin/connect')}>{account.expired ? 'تجديد الربط' : 'متابعة إلى LinkedIn'}</button>}
            {saved && <button type="button" className="button" disabled={form.processing} onClick={unlink}>حذف الربط المحلي</button>}
            {error && <p role="alert" className="form-error">{error}</p>}

            {account?.capabilities && (
                <div className="capability-list" aria-label="مصفوفة صلاحيات LinkedIn">
                    <strong>مصفوفة صلاحيات LinkedIn (مراجعة <bdi>{account.capabilities.reviewed_at}</bdi>)</strong>
                    {account.capabilities.items.map((item) => {
                        const badge = CAPABILITY_BADGES[item.status] ?? { label: item.status, tone: 'muted' };
                        return (
                            <div className="capability-row" key={item.key}>
                                <div className="draft-top">
                                    <strong>{item.label}</strong>
                                    <span className={`state-pill ${badge.tone}`}>{badge.label}</span>
                                </div>
                                <p>{item.note}</p>
                                {item.required_scopes.length > 0 && (
                                    <small className="capability-scopes">النطاقات: <bdi>{item.required_scopes.join(', ')}</bdi></small>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
        </section>
    );
}
