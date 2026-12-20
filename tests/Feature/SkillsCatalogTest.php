<?php

namespace Tests\Feature;

use App\Modules\Skills\SkillsCatalog;
use DomainException;
use Tests\TestCase;

final class SkillsCatalogTest extends TestCase
{
    public function test_catalog_defines_versioned_mock_only_skills(): void
    {
        $catalog = new SkillsCatalog;

        $this->assertCount(3, $catalog->current());
        $this->assertSame(['CMO', 'Writer', 'Reviewer'], array_map(
            fn ($skill) => $skill->department,
            $catalog->current()
        ));

        foreach ($catalog->current() as $skill) {
            $this->assertSame('1.0.0', $skill->version);
            $this->assertNotEmpty($skill->instructions);
            $this->assertCount(1, $skill->allowedMockActions);
            $catalog->assertAllowedAction(
                $skill->key, $skill->version, $skill->department, $skill->allowedMockActions[0]
            );
        }
    }

    public function test_catalog_does_not_authorize_external_publication_or_unknown_versions(): void
    {
        $catalog = new SkillsCatalog;

        foreach ([
            ['cmo-planner', '1.0.0', 'CMO', 'platform.publish'],
            ['content-writer', '2.0.0', 'Writer', 'mock.write-draft'],
            ['content-reviewer', '1.0.0', 'CMO', 'mock.review-draft'],
        ] as [$key, $version, $department, $action]) {
            try {
                $catalog->assertAllowedAction($key, $version, $department, $action);
                $this->fail('Unsupported action or skill version must fail closed.');
            } catch (DomainException $exception) {
                $this->assertSame('The pinned skill does not authorize this mock action.', $exception->getMessage());
            }
        }
    }
}
