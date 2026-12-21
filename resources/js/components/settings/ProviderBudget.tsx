import type { ProviderSettings, ProviderUsage } from '../../types/settings';

const dollars = (cents: number) => new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(cents / 100);

export function ProviderUsageSummary({ usage }: { usage: ProviderUsage }) {
    return (
        <div className="provider-usage" aria-label="استخدام ميزانية الذكاء الاصطناعي">
            <div className="provider-usage-heading"><strong>الاستخدام المحجوز</strong>{usage.month && <small dir="ltr">{usage.month} UTC</small>}</div>
            <div className="provider-metrics">
                <div><small>المحاولات المحجوزة</small><strong>{usage.attempts}</strong><small>المتاح: {usage.remaining_attempts}</small></div>
                <div><small>التكلفة التقديرية المحجوزة</small><strong dir="ltr">{dollars(usage.reserved_cents)}</strong><small>المتاح: <bdi>{dollars(usage.remaining_cents)}</bdi></small></div>
            </div>
            <p className="settings-description">تقدير محافظ يحجز كل محاولة؛ ليس فاتورة فعلية من المزود ولا ضمانًا لسعرها.</p>
        </div>
    );
}

type BudgetField = 'monthly_request_limit' | 'monthly_budget_cents' | 'per_request_cents';
const budgetFields: { key: BudgetField; label: string; hint: string }[] = [
    { key: 'monthly_request_limit', label: 'الحد الشهري للمحاولات', hint: 'كل مرحلة للوكيل قد تحجز محاولة واحدة.' },
    { key: 'monthly_budget_cents', label: 'الحد الشهري التقديري (سنت أمريكي)', hint: '100 سنت = دولار أمريكي واحد.' },
    { key: 'per_request_cents', label: 'الحجز التقديري لكل محاولة (سنت)', hint: 'اضبط تقديرًا محافظًا بنفسك بحسب نموذجك.' },
];

interface ProviderBudgetFieldsProps {
    values: Pick<ProviderSettings, BudgetField>;
    errors: Partial<Record<BudgetField, string>>;
    disabled: boolean;
    onChange: (field: BudgetField, value: number) => void;
}

export function ProviderBudgetFields({ values, errors, disabled, onChange }: ProviderBudgetFieldsProps) {
    return (
        <fieldset className="settings-fieldset">
            <legend>حدود الاستخدام</legend>
            <p className="settings-description">لا تسمح القيم الصفرية ببدء استدعاءات مدفوعة. يُطبّق الحد قبل كل محاولة، وليس بعد وصول الفاتورة.</p>
            <div className="settings-fields budget-fields">
                {budgetFields.map((field) => (
                    <div className="settings-field" key={field.key}>
                        <label htmlFor={field.key}>{field.label}</label>
                        <input id={field.key} type="number" min="0" max={field.key === 'monthly_request_limit' ? 1000000 : 100000000} step="1" required dir="ltr" inputMode="numeric"
                            value={Number.isFinite(values[field.key]) ? values[field.key] : ''}
                            onChange={(event) => onChange(field.key, event.currentTarget.valueAsNumber)} disabled={disabled}
                            aria-invalid={!!errors[field.key]} />
                        {errors[field.key] ? <p className="form-error" role="alert">{errors[field.key]}</p> : <small>{field.hint}</small>}
                    </div>
                ))}
            </div>
        </fieldset>
    );
}
