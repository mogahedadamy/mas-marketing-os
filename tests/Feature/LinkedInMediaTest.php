<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\LinkedIn\MediaLibrary;
use App\Modules\LinkedIn\MediaUpload;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LinkedInMediaTest extends TestCase
{
    use DatabaseMigrations;

    public function test_video_part_boundaries_etags_and_finalization(): void
    {
        Storage::fake('local');
        $owner = User::query()->create(['name' => 'Owner', 'email' => 'test@example.test', 'password' => 'fixture-password', 'owner_slot' => User::OWNER_SLOT]);
        $digest = hash('sha256', 'abcdef');
        Storage::disk('local')->put("li03/{$owner->id}/$digest", 'abcdef');
        $id = DB::table('linkedin_media')->insertGetId(['user_id' => $owner->id, 'digest' => $digest, 'bytes' => 6, 'mime' => 'video/mp4']);
        $items = app(MediaLibrary::class)->items($owner->id, [$id]);
        $calls = [];
        $request = function ($method, $path, $body = null) use (&$calls) {
            $calls[] = [$method, $path, $body];
            $data = match ($path) {
                'videos?action=initializeUpload' => ['value' => [
                    'video' => 'urn:li:video:1', 'uploadToken' => 'dummy', 'uploadInstructions' => [
                        ['firstByte' => 0, 'lastByte' => 3, 'uploadUrl' => 'first'],
                        ['firstByte' => 4, 'lastByte' => 5, 'uploadUrl' => 'last'],
                    ],
                ]],
                'videos/urn%3Ali%3Avideo%3A1' => ['status' => 'AVAILABLE'],
                default => [],
            };

            return new Response(new \GuzzleHttp\Psr7\Response(200, ['ETag' => $path], json_encode($data)));
        };
        $urn = app(MediaUpload::class)->prepare($owner->id, 'urn:li:person:abc', $items, $request);
        $this->assertSame('urn:li:video:1', $urn);
        $this->assertSame(['put', 'first', 'abcd'], $calls[1]);
        $this->assertSame(['put', 'last', 'ef'], $calls[2]);
        $this->assertSame(['first', 'last'], $calls[3][2]['finalizeUploadRequest']['uploadedPartIds']);
    }
}
