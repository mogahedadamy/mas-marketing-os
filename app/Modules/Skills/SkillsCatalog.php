<?php

namespace App\Modules\Skills;

use DomainException;

/**
 * A read-only, versioned catalog. No free-form skill may acquire publishing
 * permissions. Keep historical definitions if a new version is introduced.
 */
final class SkillsCatalog
{
    /** @return list<SkillDefinition> */
    public function current(): array
    {
        return [
            new SkillDefinition(
                key: 'cmo-planner',
                version: '1.0.0',
                department: 'CMO',
                instructions: 'حوّل طلب المالك إلى خطة محاكاة، وحدد مهام الكتابة والمراجعة دون أي اتصال خارجي.',
                allowedMockActions: ['mock.plan'],
                initialSummary: 'تحويل الطلب إلى خطة تجريبية.',
            ),
            new SkillDefinition(
                key: 'content-writer',
                version: '1.0.0',
                department: 'Writer',
                instructions: 'أنشئ مسودة محلية تجريبية. لا تدّعِ نتائج مثبتة ولا تنشرها.',
                allowedMockActions: ['mock.write-draft'],
                initialSummary: 'كتابة مسودة تجريبية.',
            ),
            new SkillDefinition(
                key: 'content-reviewer',
                version: '1.0.0',
                department: 'Reviewer',
                instructions: 'حدد أن المسودة محاكاة، وأحِل قرار اعتماد النسخة إلى المالك فقط.',
                allowedMockActions: ['mock.review-draft'],
                initialSummary: 'مراجعة المسودة للتحقق البشري.',
            ),
        ];
    }

    public function assertAllowedAction(
        string $key,
        string $version,
        string $department,
        string $action,
    ): void {
        foreach ($this->current() as $definition) {
            if ($definition->key === $key
                && $definition->version === $version
                && $definition->department === $department
                && in_array($action, $definition->allowedMockActions, true)) {
                return;
            }
        }

        throw new DomainException('The pinned skill does not authorize this mock action.');
    }
}
