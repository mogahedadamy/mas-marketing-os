import { useForm } from '@inertiajs/react';
import { GitBranch, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import type { AgentModelRouteItem, ProviderConnectionItem } from '../../types/expansion';

function RoleRouteCard({
    route,
    connections,
}: {
    route: AgentModelRouteItem;
    connections: ProviderConnectionItem[];
}) {
    const form = useForm({
        role_key: route.role_key,
        connection_id: route.connection_id ? String(route.connection_id) : '',
        model: route.model ?? '',
        is_enabled: route.is_enabled,
    });

    const selectedConn = connections.find((c) => String(c.id) === form.data.connection_id) ?? null;
    const availableModels = selectedConn?.models ?? [];

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/settings/delegation', { preserveScroll: true });
    };

    return (
        <form className="delegation-card" onSubmit={submit}>
            <div className="draft-top">
                <div>
                    <strong>{route.label}</strong>
                    <small className="delegation-desc">{route.description}</small>
                </div>
                <span className={`state-pill ${route.connection_id && route.model ? 'success' : 'muted'}`}>
                    {route.connection_id && route.model ? 'مُوكَّل' : 'الإعداد الرئيسي'}
                </span>
            </div>

            <div className="settings-fields">
                <div className="settings-field">
                    <label htmlFor={`route-conn-${route.role_key}`}>الاتصال / المفتاح</label>
                    <select
                        id={`route-conn-${route.role_key}`}
                        value={form.data.connection_id}
                        onChange={(e) => {
                            const nextId = e.target.value;
                            const nextConn = connections.find((c) => String(c.id) === nextId);
                            form.setData({
                                ...form.data,
                                connection_id: nextId,
                                model: nextConn?.default_model ?? nextConn?.models[0]?.id ?? '',
                            });
                        }}
                    >
                        <option value="">استخدام المزوّد الرئيسي</option>
                        {connections.map((conn) => (
                            <option key={conn.id} value={String(conn.id)}>{conn.label}</option>
                        ))}
                    </select>
                </div>

                <div className="settings-field">
                    <label htmlFor={`route-model-${route.role_key}`}>المودل المخصّص للقسم</label>
                    <input
                        id={`route-model-${route.role_key}`}
                        list={`route-models-list-${route.role_key}`}
                        dir="ltr"
                        maxLength={100}
                        disabled={!form.data.connection_id}
                        placeholder={form.data.connection_id ? 'اختر أو اكتب معرّف المودل' : 'يتبع الإعداد الرئيسي'}
                        value={form.data.model}
                        onChange={(e) => form.setData('model', e.target.value)}
                    />
                    <datalist id={`route-models-list-${route.role_key}`}>
                        {availableModels.map((m) => (
                            <option key={m.id} value={m.id}>{m.label}</option>
                        ))}
                    </datalist>
                </div>
            </div>

            {selectedConn && availableModels.length > 0 && (
                <div className="model-chips" role="group" aria-label={`مودلات ${route.label}`}>
                    {availableModels.slice(0, 6).map((m) => (
                        <button
                            key={m.id}
                            type="button"
                            className={`model-chip ${form.data.model === m.id ? 'is-selected' : ''}`}
                            dir="ltr"
                            onClick={() => form.setData('model', m.id)}
                        >
                            {m.label}
                        </button>
                    ))}
                </div>
            )}

            <div className="delegation-footer">
                {form.recentlySuccessful && <small className="model-discovery-note is-live">تم حفظ التوكيل.</small>}
                <button type="submit" className="button outline small" disabled={form.processing}>
                    <Save size={13} /> حفظ توكيل القسم
                </button>
            </div>
        </form>
    );
}

export function DelegationMatrixSection({
    routes = [],
    connections = [],
}: {
    routes?: AgentModelRouteItem[];
    connections?: ProviderConnectionItem[];
}) {
    if (routes.length === 0) return null;

    return (
        <section className="settings-fieldset multi-brand-section" aria-label="توزيع المودلات على الأقسام">
            <legend><GitBranch size={15} aria-hidden="true" /> توكيل المودلات للأقسام (Orchestrator Delegation)</legend>
            <p className="settings-description">اختر لكل قسم اتصالًا ومودلًا خاصًا به. يمكنك توكيل جميع الأقسام بمودلات مختلفة من <strong>نفس مفتاح Token Router</strong> أو بمفاتيح مستقلة.</p>
            <div className="delegation-grid">
                {routes.map((route) => (
                    <RoleRouteCard key={route.role_key} route={route} connections={connections} />
                ))}
            </div>
        </section>
    );
}
