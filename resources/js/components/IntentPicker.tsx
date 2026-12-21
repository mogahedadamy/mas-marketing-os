import type { RequestIntent, ResolvedIntent } from '../types/agency';

export const intentLabels: Record<ResolvedIntent, string> = {
    dialogue: 'حوار مع المدير',
    content: 'صناعة المحتوى',
    strategy: 'خطة تسويقية',
    status: 'متابعة العمل',
    advice: 'استشارة',
    memory: 'ذاكرة المحادثة',
    clarify: 'طلب توضيح',
    unsupported: 'طلب غير متاح',
};

interface IntentPickerProps {
    value: RequestIntent;
    disabled: boolean;
    onChange: (intent: RequestIntent) => void;
}

export function IntentPicker({ value, disabled, onChange }: IntentPickerProps) {
    return (
        <div className="intent-picker">
            <label htmlFor="request-intent">نوع الطلب</label>
            <select id="request-intent" value={value} disabled={disabled} onChange={(event) => onChange(event.target.value as RequestIntent)}>
                <option value="auto">تلقائي</option>
                {(['dialogue', 'content', 'strategy', 'status', 'advice'] as const).map((intent) => (
                    <option key={intent} value={intent}>{intentLabels[intent]}</option>
                ))}
            </select>
        </div>
    );
}
