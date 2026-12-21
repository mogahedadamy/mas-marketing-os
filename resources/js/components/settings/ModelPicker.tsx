import { LoaderCircle, Sparkles } from 'lucide-react';
import type { ProviderModelOption } from '../../types/settings';

interface ModelPickerProps {
    value: string;
    options: ProviderModelOption[];
    source: 'live' | 'fallback';
    statusMessage: string | null;
    error?: string;
    loading: boolean;
    disabled: boolean;
    required: boolean;
    onChange: (value: string) => void;
    onDiscover: () => void;
}

export function ModelPicker({
    value, options, source, statusMessage, error, loading, disabled, required, onChange, onDiscover,
}: ModelPickerProps) {
    return (
        <div className="settings-field model-picker-field">
            <div className="model-picker-label-row">
                <label htmlFor="provider-model">معرّف النموذج</label>
                <button
                    type="button"
                    className="button outline small discover-models-btn"
                    onClick={onDiscover}
                    disabled={disabled || loading}
                >
                    {loading ? <LoaderCircle size={14} className="spinner" aria-hidden="true" /> : <Sparkles size={14} aria-hidden="true" />}
                    جلب النماذج تلقائيًا
                </button>
            </div>
            <input
                id="provider-model"
                list="provider-models-list"
                value={value}
                maxLength={100}
                dir="ltr"
                placeholder="اختر من القائمة أو اكتب معرّف النموذج"
                onChange={(event) => onChange(event.target.value)}
                disabled={disabled}
                required={required}
                aria-invalid={!!error}
            />
            <datalist id="provider-models-list">
                {options.map((item) => (
                    <option key={item.id} value={item.id}>{item.label}</option>
                ))}
            </datalist>
            {statusMessage && (
                <small className={`model-discovery-note ${source === 'live' ? 'is-live' : ''}`} role="status">
                    {statusMessage}
                </small>
            )}
            {options.length > 0 && (
                <div className="model-chips" role="group" aria-label="النماذج المقترحة">
                    {options.slice(0, 8).map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            className={`model-chip ${value === item.id ? 'is-selected' : ''}`}
                            onClick={() => onChange(item.id)}
                            disabled={disabled}
                            dir="ltr"
                            title={item.id}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>
            )}
            {error && <p className="form-error" role="alert">{error}</p>}
        </div>
    );
}
