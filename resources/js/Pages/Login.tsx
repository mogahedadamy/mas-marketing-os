import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft, LockKeyhole, ShieldCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { BrandMark } from '../components/BrandMark';
import { FlashNotice } from '../components/FlashNotice';
import type { SharedPageProps } from '../types/agency';

export default function Login({ flash }: SharedPageProps) {
    const form = useForm({ email: '', password: '' });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    };
    return (
        <main className="login-page" dir="rtl">
            <Head title="تسجيل الدخول" />
            <section className="login-brand-panel">
                <BrandMark />
                <div className="login-brand-copy">
                    <span className="login-private"><ShieldCheck size={17} /> مساحة عمل خاصة</span>
                    <h1>أدر وكالتك التسويقية من محادثة واحدة.</h1>
                    <p>خطط مع مدير الوكالة، تابع مهام الوكلاء، وراجع المحتوى قبل الموافقة.</p>
                </div>
                <span className="login-brand-footer">MAS Smart Solution · Suda Technologies</span>
            </section>
            <section className="login-form-section">
                <div className="login-mobile-brand"><BrandMark /></div>
                <div className="login-form-card">
                    <div className="login-lock"><LockKeyhole size={25} /></div>
                    <h2>أهلًا بعودتك</h2>
                    <p className="login-subtitle">سجّل الدخول إلى مساحتك الشخصية.</p>
                    <FlashNotice flash={flash} />
                    <form onSubmit={submit} className="login-form">
                        <div className="form-field">
                            <label htmlFor="email">البريد الإلكتروني</label>
                            <input id="email" type="email" dir="ltr" name="email" autoComplete="email" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} aria-invalid={!!form.errors.email} aria-describedby={form.errors.email ? 'email-error' : undefined} />
                            {form.errors.email && <p id="email-error" className="form-error" role="alert">{form.errors.email}</p>}
                        </div>
                        <div className="form-field">
                            <label htmlFor="password">كلمة المرور</label>
                            <input id="password" type="password" dir="ltr" name="password" autoComplete="current-password" required value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} aria-invalid={!!form.errors.password} aria-describedby={form.errors.password ? 'password-error' : undefined} />
                            {form.errors.password && <p id="password-error" className="form-error" role="alert">{form.errors.password}</p>}
                        </div>
                        <button className="button primary login-submit" type="submit" disabled={form.processing}>{form.processing ? 'جاري التحقق...' : 'تسجيل الدخول'}<ArrowLeft size={19} /></button>
                    </form>
                </div>
            </section>
        </main>
    );
}
