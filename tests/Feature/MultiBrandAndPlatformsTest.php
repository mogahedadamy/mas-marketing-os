<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\CommunityItem;
use App\Models\CreativeBrief;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Modules\Agency\CommunityTriageService;
use App\Modules\Agency\CreativeBriefService;
use App\Modules\AI\AiFailure;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Operations\WorkspaceBackup;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Platforms\PlatformRegistry;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class MultiBrandAndPlatformsTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'exp01@example.test',
            'password' => 'fixture-password',
        ]);
        $this->actingAs($this->owner);
    }

    public function test_multi_brand_crud_encryption_conversation_binding_and_fail_closed_consent(): void
    {
        $secretPhrase = 'Suda Technologies internal positioning note';
        $this->post(route('brands.store'), [
            'name' => 'Suda Technologies',
            'tagline' => 'بناء منتجات برمجية موثوقة',
            'profile' => $secretPhrase,
            'share_with_ai' => true,
        ])->assertSessionHasNoErrors();

        $brand = Brand::query()->firstOrFail();
        $raw = DB::table('brands')->where('id', $brand->id)->value('profile_data');
        $this->assertStringNotContainsString($secretPhrase, (string) $raw);

        $this->post(route('conversations.create'), ['title' => 'Suda thread', 'brand_id' => $brand->id])
            ->assertRedirect();
        $conversation = $this->owner->conversations()->latest('id')->firstOrFail();
        $this->assertSame($brand->id, $conversation->brand_id);

        $run = app(SubmitWork::class)->submit($conversation, 'اكتب منشورًا عن إطلاق ميزة جديدة');
        $this->assertSame($brand->id, $run->brand_snapshot['brand_id']);
        $this->assertStringContainsString($secretPhrase, (string) app(BrandMemory::class)->forAi($run));

        // Revoking consent on the brand fails closed for pending runs.
        $this->post(route('brands.update', $brand->id), [
            'name' => 'Suda Technologies',
            'profile' => $secretPhrase,
            'share_with_ai' => false,
            'revision' => $brand->revision,
        ])->assertSessionHasNoErrors();

        $this->expectException(AiFailure::class);
        app(BrandMemory::class)->forAi($run->fresh());
    }

    public function test_platform_registry_limits_and_labeled_account_crud(): void
    {
        $registry = app(PlatformRegistry::class);
        $this->assertSame(['linkedin', 'x', 'instagram', 'facebook'], $registry->ids());
        $this->assertSame(280, $registry->get('x')->maxCharacters());
        $this->assertSame(3000, $registry->get('linkedin')->maxCharacters());

        $conversation = $this->owner->conversations()->create(['title' => 'Platforms']);
        $run = app(SubmitWork::class)->submit($conversation, 'اكتب منشورًا قصيرًا');
        app(RunPipeline::class)->execute($run->id);
        $draft = $run->fresh()->draft;

        // X rejects > 280 chars.
        $this->post(route('drafts.edit', $draft->id), [
            'revision' => $draft->revision,
            'destination_platform' => 'x',
            'execution_mode' => 'manual',
            'content' => str_repeat('a', 281),
        ])->assertSessionHasErrors('content');

        // X rejects linkedin_api mode.
        $this->post(route('drafts.edit', $draft->id), [
            'revision' => $draft->revision,
            'destination_platform' => 'x',
            'execution_mode' => 'linkedin_api',
            'content' => 'Short post for X',
        ])->assertSessionHasErrors('execution_mode');

        // X accepts <= 280 chars in manual mode.
        $this->post(route('drafts.edit', $draft->id), [
            'revision' => $draft->revision,
            'destination_platform' => 'x',
            'execution_mode' => 'manual',
            'content' => 'Short valid post for X platform.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('x', $draft->fresh()->destination_platform);
        $this->assertSame('manual:x', $draft->fresh()->destination_account_key);

        // Labeled account CRUD.
        $brand = Brand::query()->create([
            'user_id' => $this->owner->id,
            'slug' => 'hesabaty',
            'name' => 'حساباتي',
            'profile_data' => ['profile' => 'تطبيق محاسبة'],
            'share_with_ai' => false,
            'revision' => 1,
            'consent_revision' => 1,
        ]);
        $this->post(route('platforms.accounts.store'), [
            'platform' => 'x',
            'brand_id' => $brand->id,
            'label' => 'حساباتي على X',
            'handle' => '@hesabaty',
        ])->assertSessionHasNoErrors();

        $account = PlatformAccount::query()->firstOrFail();
        $this->assertSame('hesabaty', $account->handle);
        $this->delete(route('platforms.accounts.destroy', $account->id))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('platform_accounts', 0);
    }

    public function test_pilot_check_command_and_backup_round_trip_cover_new_tables(): void
    {
        $exit = Artisan::call('mas:pilot-check', ['--json' => true]);
        $this->assertSame(0, $exit);
        $decoded = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($decoded['owner_present']);
        $this->assertCount(5, $decoded['checklist']);

        $brand = Brand::query()->create([
            'user_id' => $this->owner->id,
            'slug' => 'mas-smart',
            'name' => 'MAS Smart Solution',
            'profile_data' => ['profile' => 'Private brand ciphertext check'],
            'share_with_ai' => false,
            'revision' => 1,
            'consent_revision' => 1,
        ]);
        PlatformAccount::query()->create([
            'user_id' => $this->owner->id,
            'brand_id' => $brand->id,
            'platform' => 'instagram',
            'account_key' => 'instagram:mas',
            'label' => 'MAS IG',
        ]);
        $conversation = $this->owner->conversations()->create(['title' => 'Backup', 'brand_id' => $brand->id]);
        $run = app(SubmitWork::class)->submit($conversation, 'منشور للنسخ الاحتياطي');
        app(RunPipeline::class)->execute($run->id);
        $draft = $run->fresh()->draft;
        app(CreativeBriefService::class)->generateForDraft($draft->id, $this->owner->id, 'carousel');
        app(CommunityTriageService::class)->create($this->owner->id, ['platform' => 'linkedin', 'comment_text' => 'تعليق مشفر للنسخ']);

        $path = sys_get_temp_dir().'/mas_exp01_backup_'.uniqid().'.json';
        try {
            $backup = app(WorkspaceBackup::class);
            $export = $backup->exportToFile($path);
            $this->assertSame(1, $export['counts']['brands']);
            $this->assertSame(1, $export['counts']['platform_accounts']);
            $this->assertSame(1, $export['counts']['creative_briefs']);
            $this->assertSame(1, $export['counts']['community_items']);

            $archive = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('Private brand ciphertext check', json_encode($archive['tables']['brands'], JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('تعليق مشفر للنسخ', json_encode($archive['tables']['community_items'], JSON_UNESCAPED_UNICODE));

            DB::table('community_items')->delete();
            DB::table('creative_briefs')->delete();
            DB::table('platform_accounts')->delete();
            DB::table('brands')->delete();

            $backup->restoreFromFile($path, true);
            $this->assertSame(1, Brand::query()->count());
            $this->assertSame(1, PlatformAccount::query()->count());
            $this->assertSame(1, CreativeBrief::query()->count());
            $this->assertSame('تعليق مشفر للنسخ', CommunityItem::query()->firstOrFail()->comment_text);
        } finally {
            @unlink($path);
        }
    }
}
