<?php

namespace App\Modules\LinkedIn;

use RuntimeException;

final class MediaUpload
{
    public function __construct(private MediaLibrary $library) {}

    public function prepare(int $owner, string $author, array $items, callable $request): string
    {
        $stored = $this->library->items($owner, array_column($items, 'id'));
        throw_unless($items == $stored, RuntimeException::class);
        $files = array_map(fn ($item) => $this->library->read($owner, $item), $stored);
        $data = count($files) > 1 ? CarouselPdf::render($files) : $files[0];
        $type = count($files) > 1 ? 'document' : match ($stored[0]['mime']) {
            'video/mp4' => 'video', 'application/pdf' => 'document',
            'image/jpeg', 'image/png' => 'image',
        };
        $payload = ['owner' => $author];
        if ($type === 'video') {
            $payload += ['fileSizeBytes' => strlen($data), 'uploadCaptions' => false, 'uploadThumbnail' => false];
        }
        $path = $type.'s';
        $init = $request('post', "$path?action=initializeUpload", ['initializeUploadRequest' => $payload])->json('value');
        $urn = $init[$type] ?? '';
        throw_unless(preg_match("/^urn:li:$type:[a-zA-Z0-9_-]+$/D", $urn), RuntimeException::class);
        if ($type === 'video') {
            $this->video($request, $data, $init);
        } else {
            $request('put', $init['uploadUrl'], $data);
        }
        foreach ([0, 1, 2, 4, 6] as $delay) {
            sleep($delay);
            $status = $request('get', "$path/".rawurlencode($urn))->json('status');
            if ($status === 'AVAILABLE') {
                return $urn;
            }
            if (! in_array($status, ['PROCESSING', 'WAITING_UPLOAD'], true)) {
                break;
            }
        }
        throw new RuntimeException('Media not ready.');
    }

    private function video(callable $request, string $data, array $init): void
    {
        $offset = 0;
        $ids = [];
        foreach ($init['uploadInstructions'] as $part) {
            $last = $part['lastByte'];
            throw_unless($part['firstByte'] === $offset && is_int($last) && $last >= $offset
                && $last < strlen($data) && count($ids) < 10, RuntimeException::class);
            $response = $request('put', $part['uploadUrl'], substr($data, $offset, $last - $offset + 1));
            $id = trim((string) $response->header('ETag'), '" ');
            throw_if($id === '', RuntimeException::class);
            $ids[] = $id;
            $offset = $last + 1;
        }
        throw_unless($offset === strlen($data), RuntimeException::class);
        $request('post', 'videos?action=finalizeUpload', ['finalizeUploadRequest' => [
            'video' => $init['video'], 'uploadToken' => $init['uploadToken'], 'uploadedPartIds' => $ids,
        ]]);
    }
}
