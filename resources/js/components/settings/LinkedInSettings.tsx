import { useForm } from '@inertiajs/react';
import type { CapabilityStatus, LinkedInCapabilitiesMatrix } from '../../types/publishing';

export interface LinkedInStatus {
    options?: string[];
    verified_at?: string | null;
    health_reason?: string | null;
    paused?: boolean;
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
    const connect = (purpose: string) => { form.transform(() => ({ purpose })); form.post('/linkedin/connect'); };
    const scopes = account?.capabilities?.granted_scopes ?? [];
    const unlink = () => {
        if (window.confirm('حذف بيانات الربط من الوكالة؟ ستبقى صلاحية التطبيق في LinkedIn إلى أن تلغيها هناك.')) {
            form.post('/linkedin/disconnect', { preserveScroll: true });
        }
    };

    return (
        <section className="settings-form" aria-label="حساب LinkedIn">
            <h3>صحة اتصال LinkedIn</h3>
            <strong>{account?.expired ? 'انتهت صلاحية الربط' : account?.connected ? 'الحساب مرتبط' : 'الحساب غير مرتبط'}</strong>
            {account?.health_reason?.startsWith('http_') && <p role="alert">رفض LinkedIn الطلب ({account.health_reason.slice(5)}). أعد التفويض وراجع المسودات.</p>}
            {account?.name && <bdi>{account.name}</bdi>}
            {account?.expires_at && <p>انتهاء الصلاحية حسب توقيت جهازك · <bdi>{new Date(account.expires_at).toLocaleString('ar')}</bdi></p>}
            <p className="settings-description">آخر تحقق من الهوية عبر LinkedIn بتوقيت UTC · <bdi>{account?.verified_at ?? 'غير متحقق'}</bdi>
                <br />الحالة حسب آخر تفويض محفوظ. لا يتم فحص الصلاحيات مباشرة عند فتح الصفحة.
                <br />حصص التطبيق والحساب غير متاحة هنا. التعليقات للمراجعة والنسخ اليدوي.
                <br />الصفحات · {scopes.includes('w_organization_social') ? 'تحتاج تحقق الدور قبل الإرسال' : 'غير مصرّح بها'}
                <br />{account?.paused ? 'الإيقاف العام مفعّل' : 'الإيقاف العام غير مفعّل'}</p>
            {!account?.configured ? <p role="status">يلزم إعداد تطبيق LinkedIn على الخادم أولًا.</p> :
                !account.paused && <><button className="button" disabled={form.processing} type="button"
                    onClick={() => connect('identity')}>{saved ? 'تجديد الربط بالصلاحيات المحفوظة' : 'متابعة إلى LinkedIn'}</button>
                    {saved && account.options?.map(option => (
                        <button className="button" type="button" disabled={form.processing} key={option}
                            onClick={() => connect(option)}>
                            {option === 'publish' ? 'استكمال صلاحية النشر' : option === 'analytics' ? 'طلب إذن التحليلات' : 'طلب صلاحيات صفحات الشركات'}
                        </button>
                    ))}</>}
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
