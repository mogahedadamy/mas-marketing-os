<?php

namespace App\Modules\Orchestration;

use Illuminate\Support\Str;

/**
 * Deliberately deterministic, local simulation; no AI or social platform API.
 */
final class MockContentWriter
{
    public function write(string $brief, array $brand = []): string
    {
        $brief = Str::limit(trim($brief), 600);

        $positioning = trim($brand['positioning'] ?? '');
        $profile = trim($brand['profile'] ?? '');
        $identity = Str::limit($positioning !== '' ? $positioning : $profile, 240);
        $context = $identity !== '' ? "سياق العلامة المعتمد (للمحاكاة): {$identity}\n\n" : '';

        return "مسودة تجريبية — LinkedIn\n\n"
            ."الموضوع المطلوب: {$brief}\n\n"
            .$context
            ."نشارككم فكرة للعمل والنقاش. ما التجربة أو الدرس الذي تعلمتموه بشأن هذا الموضوع؟\n\n"
            .'هذه محاكاة محلية بدون نموذج ذكاء اصطناعي أو نشر فعلي. راجع المحتوى قبل اعتماده.';
    }
}
