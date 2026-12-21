<?php

namespace App\Modules\Agency;

/** Read-only catalog of the 7 software agency departments (D-014: zero external permissions). */
final class DepartmentCatalog
{
    /** @return list<array{id: string, name: string, role: string, skills: list<string>, external_permissions: string}> */
    public static function all(): array
    {
        return [
            [
                'id' => 'strategy',
                'name' => 'الاستراتيجية والتخطيط',
                'role' => 'CMO / Strategy',
                'skills' => ['cmo-planner', 'campaign.strategy'],
                'external_permissions' => 'none',
            ],
            [
                'id' => 'research',
                'name' => 'الأبحاث والجمهور',
                'role' => 'Research & Audience',
                'skills' => ['campaign.audience', 'research.angles'],
                'external_permissions' => 'none',
            ],
            [
                'id' => 'content',
                'name' => 'صناعة المحتوى والتحرير',
                'role' => 'Content Writer',
                'skills' => ['content-writer', 'campaign.editorial'],
                'external_permissions' => 'none',
            ],
            [
                'id' => 'creative',
                'name' => 'التصميم والإبداع البصري',
                'role' => 'Creative Director',
                'skills' => ['creative.visual-brief'],
                'external_permissions' => 'none',
            ],
            [
                'id' => 'community',
                'name' => 'إدارة المجتمع والتعليقات',
                'role' => 'Community Manager',
                'skills' => ['community.triage-reply'],
                'external_permissions' => 'none',
            ],
            [
                'id' => 'analytics',
                'name' => 'التحليلات والقياس',
                'role' => 'Analytics Lead',
                'skills' => ['analytics.snapshot', 'campaign.measurement'],
                'external_permissions' => 'none',
            ],
            [
                'id' => 'compliance',
                'name' => 'الجودة والامتثال',
                'role' => 'Compliance Reviewer',
                'skills' => ['content-reviewer', 'safety.kill-switch'],
                'external_permissions' => 'none',
            ],
        ];
    }
}
