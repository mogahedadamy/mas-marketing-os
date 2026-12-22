<?php

namespace App\Modules\LinkedIn;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class MediaLibrary
{
    public function save(int $owner, UploadedFile $file): void
    {
        $mime = $file->getMimeType();
        $image = in_array($mime, ['image/jpeg', 'image/png'], true);
        $size = $image ? @getimagesize($file->getPathname()) : null;
        if (($image && (! $size || $size['mime'] !== $mime || $size[0] * $size[1] > 24000000))
            || (! $image && ! in_array($mime, ['video/mp4', 'application/pdf'], true))
            || $file->getSize() > ($image ? 5 : 20) * 1048576) {
            throw ValidationException::withMessages(['file' => 'راجع صيغة الملف وحجمه وأبعاد الصورة.']);
        }
        $digest = hash_file('sha256', $file->getPathname());
        $file->storeAs("li03/$owner", $digest, 'local');
        DB::table('linkedin_media')->upsert([[
            'user_id' => $owner, 'digest' => $digest, 'mime' => $mime, 'bytes' => $file->getSize(),
        ]], ['user_id', 'digest'], ['bytes']);
    }

    public function items(int $owner, ?array $ids = null): array
    {
        $query = DB::table('linkedin_media')->where('user_id', $owner)->latest('id');
        if ($ids === null) {
            return $query->limit(100)->get(['id', 'mime', 'bytes'])->all();
        }
        $rows = $query->whereIn('id', $ids)->get(['id', 'mime', 'digest', 'bytes'])->keyBy('id');
        if ($rows->count() !== count($ids) || $rows->sum('bytes') > 20 * 1048576
            || (count($ids) > 1 && $rows->contains(fn ($row) => $row->mime !== 'image/jpeg'))) {
            throw ValidationException::withMessages(['media' => 'اختر ملفاً واحداً أو صور JPEG مختلفة بمجموع لا يتجاوز 20 ميغابايت.']);
        }

        return array_map(fn ($id) => (array) $rows[$id], array_values($ids));
    }

    public function read(int $owner, array $item): string
    {
        $bytes = Storage::disk('local')->get("li03/$owner/".$item['digest']);
        throw_unless(hash_equals($item['digest'], hash('sha256', $bytes)), \RuntimeException::class);

        return $bytes;
    }
}
