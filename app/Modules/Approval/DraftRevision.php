<?php

namespace App\Modules\Approval;

use App\Models\Draft;
use Illuminate\Validation\ValidationException;

final class DraftRevision
{
    /**
     * Call only while holding a database write lock on the draft.
     */
    public function assertCurrent(Draft $draft, int $expectedRevision): void
    {
        if ($draft->revision !== $expectedRevision) {
            throw ValidationException::withMessages([
                'revision' => 'تغيرت نسخة المسودة. حدّث الصفحة وراجع النسخة الحالية قبل اتخاذ القرار.',
            ]);
        }
    }
}
