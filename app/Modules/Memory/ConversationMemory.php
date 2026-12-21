<?php

namespace App\Modules\Memory;

use App\Models\Conversation;
use App\Models\ConversationNote;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;

final class ConversationMemory
{
    /** Only the private workspace should render this value. Never append it to chat or model context. */
    public function read(Conversation $conversation): ?string
    {
        $record = ConversationNote::query()->where('conversation_id', $conversation->id)
            ->whereIn('conversation_id', $this->owned($conversation)->select('id'))->first();

        try {
            return $record?->note;
        } catch (DecryptException) {
            return null;
        }
    }

    /** Non-null responses are safe for the transcript. The command itself is private. */
    public function handle(Conversation $conversation, #[\SensitiveParameter] string $text): ?string
    {
        $text = trim($text);
        if (preg_match('/^(?:ماذا تتذكر|شنو متذكر|اعرض الذاكرة|what do you remember|show memory)[؟?.!]*$/iuD', $text)) {
            return $this->read($conversation) === null
                ? 'لا توجد ملاحظة متاحة لهذه المحادثة.'
                : 'يمكنك مراجعة الملاحظة في ذاكرة المحادثة.';
        }

        $erase = preg_match('/^(?:[اإأ]نس[َ]?[ىا]? الذاكرة|امسح الذاكرة|forget (?:this |the |my )?memory|clear memory)[.!]*$/iuD', $text);
        if (! $erase && ! preg_match('/^(?:تذكر|remember)(?=\s|[:：]|$)/iu', $text)) {
            return null;
        }

        $note = null;
        if (! $erase) {
            if (! preg_match('/^(?:تذكر(?:\s+[أإا]نّ?)?|remember(?:\s+that)?)[\s:：]+(.+)$/isuD', $text, $match)
                || ! $this->valid($note = trim($match[1]))) {
                return 'لم أغيّر الذاكرة. اكتب «تذكر أن» ثم ملاحظة دون أسرار أو بيانات دخول، بحد أقصى 800 حرف.';
            }
        }

        return DB::transaction(function () use ($conversation, $note): string {
            $this->owned($conversation)->lockForUpdate()->firstOrFail();
            $key = ['conversation_id' => $conversation->id];
            if ($note === null) {
                ConversationNote::query()->where($key)->delete();

                return 'مسحت ملاحظة هذه المحادثة.';
            }

            ConversationNote::query()->updateOrCreate($key, ['note' => $note]);

            return 'حفظت الملاحظة الحالية لهذه المحادثة محليًا. يمكنك استبدالها بأمر «تذكر أن» أو حذفها بأمر «انسَ الذاكرة».';
        }, 3);
    }

    private function owned(Conversation $conversation): \Illuminate\Database\Eloquent\Builder
    {
        return Conversation::query()->whereKey($conversation->id)->where('user_id', $conversation->user_id)
            ->whereHas('user', fn ($query) => $query->where('owner_slot', User::OWNER_SLOT));
    }

    private function valid(#[\SensitiveParameter] string $note): bool
    {
        return mb_strlen($note) <= 800 && preg_match('/[\p{L}\p{N}]/u', $note)
            && ! preg_match('/^(?:[أإا]نّ?|that)$/iuD', $note)
            && ! preg_match('/[\p{Cc}\p{Cf}]/u', $note)
            && ! preg_match('/(?:كلمة\s*(?:المرور|السر)|رمز الدخول|مفتاح\s*(?:api|الوصول)|password|passphrase|api[_ -]?key|secret|access[_ -]?token|bearer\s+|private key|sk-[\w-]{6,}|gh[pousr]_\w+|github_pat_|xox[baprs]-|AIza[\w-]{10,}|eyJ[\w-]+\.[\w-]+\.)/iu', $note);
    }
}
