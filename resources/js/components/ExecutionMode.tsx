import { AlertCircle, FlaskConical, Sparkles } from 'lucide-react';
import type { AIConfiguration, AIMode, AIProvenance } from '../types/agency';

interface ExecutionModeProps {
    mode: AIMode;
    ai: AIConfiguration;
}

export function ExecutionMode({ mode, ai }: ExecutionModeProps) {
    const mock = mode === 'mock';
    const configured = mode === 'ai' && ai?.configured;
    const label = mock ? 'بيئة محاكاة' : configured ? 'ذكاء اصطناعي مهيأ' : 'الذكاء الاصطناعي غير مهيأ';
    const Icon = mock ? FlaskConical : configured ? Sparkles : AlertCircle;

    return (
        <span className={`execution-badge ${mock ? 'mock' : configured ? 'configured' : 'unavailable'}`} aria-label={label} title={label}>
            <Icon size={16} aria-hidden="true" /> <span>{label}</span>
        </span>
    );
}

export function ResultProvenance({ result }: { result: AIProvenance }) {
    const isAI = result.ai_mode === 'ai';
    return (
        <div className="result-provenance" aria-label="طريقة إنتاج المحتوى">
            {isAI ? <Sparkles size={13} aria-hidden="true" /> : <FlaskConical size={13} aria-hidden="true" />}
            <span>{isAI ? 'ذكاء اصطناعي' : 'محاكاة'}</span>
            {isAI && result.ai_provider && <bdi className="provider-name">{result.ai_provider}{result.ai_model ? ` / ${result.ai_model}` : ''}</bdi>}
        </div>
    );
}
