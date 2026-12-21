<?php

namespace App\Modules\Intent;

/** Conservative bilingual signals, not an NLP model or an authorization check. */
final class IntentRules
{
    public function normalize(string $text): string
    {
        $text = strtr(mb_strtolower($text), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', '’' => "'"]);
        $text = preg_replace('/[\p{M}\p{Cf}\x{0640}]/u', '', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    public function externalAction(string $text): bool
    {
        return $this->has($text, [
            '(?:و)?(?:انشر(?:ه|ها)?|تنشر)|(?:ب)?نشر (?:المنشور|المحتوي|الرد|تلقائيا|الان)',
            'قم (?:بالنشر|بارسال|بالرد)|جدول (?:المنشور|النشر|هذا)|جدولة (?:النشر|المنشورات)',
            '(?:و)?ارسل (?:رسالة|رسائل|ردا?|تعليقا?|دعوة|دعوات)|(?:و)?رد علي (?:التعليق|التعليقات|الرسالة|الرسائل)|علق علي',
            '(?:و)?احذف|امسح (?:المنشور|الحساب)|اعمل لايك|اعجب (?:بالمنشور|بالتعليق)|تابع (?:الحساب|حسابا)',
            '(?:و)?اربط|(?:ب)?ربط (?:حساب|الحساب)|تسجيل الدخول',
            'publish|post (?:this|it|to|on)|auto[ -]?post|schedule (?:a |the )?(?:post|posts|publication|this|it)',
            'send (?:a |the |direct )?(?:message|messages|dm|dms|reply|replies|comment|comments)|reply to|respond to (?:comments|messages)|comment on',
            'delete (?:the |a )?(?:post|account|comment)|(?:like|follow) (?:a |the )?(?:post|account|comment)|connect (?:my |a |the )?account|log in to',
        ]);
    }

    public function negatesContent(string $text): bool
    {
        return $this->has($text, [
            'لا (?:تكتب|تنشي|تنشئ|تصيغ|تعد|تعمل|تسوي|تجهز|تنتج|اريد|احتاج)|ما\s*(?:داير|عايز|تكتب|تعمل)',
            'بدون (?:منشور|مسودة|محتوي)|ليس (?:منشورا|منشور|محتوي)',
            '(?:do not|don\'t|not to|never) (?:write|create|draft|generate|prepare|make|want|need)',
            'no (?:post|draft|content)|not a (?:post|draft)',
        ]);
    }

    public function contentMention(string $text): bool
    {
        return $this->has($text, [
            '(?:و|ف)?(?:ل|لل|ب|ال|بال)?(?:محتوي|منشور(?:ا|ات)?|مسودة|بوست|تدوينة)',
            'صياغة منشور|كتابة محتوي|(?:post|posts|content|draft|caption)s?|linkedin article',
        ]);
    }

    public function contentRequest(string $text): bool
    {
        // Compatibility with concise content labels; mere mentions such as
        // "the post was good" must not trigger provider work.
        $shortRequests = [
            'خطة', 'خطه', 'خطة محتوي', 'خطه محتوي', 'محتوي', 'محتوي تقني', 'محتوي تسويقي',
            'منشور', 'مسودة', 'بوست', 'content plan', 'post', 'draft', 'plan',
        ];

        return in_array($text, $shortRequests, true)
            || ($this->contentMention($text) && $this->writingRequest($text));
    }

    public function writingRequest(string $text): bool
    {
        return $this->has($text, [
            '(?:و)?(?:اكتب(?:لي|لنا)?|خطط|انشي|انشئ|صغ|صمم|جهز|اعد|اعمل|سوي|اصنع|ولد|اخرج|حضر|اريد|عايز|داير)',
            'write|draft (?:a|the|my)|create|generate|compose|prepare|make|i want|i need',
        ]);
    }

    public function informational(string $text): bool
    {
        return preg_match('/[؟?]\s*$/u', $text) === 1
            || $this->has($text, ['هل|ما معني|اشرح|وضح|explain|describe|what (?:is|are)|can you tell']);
    }

    /** @return list<MessageIntent> */
    public function localIntents(string $text): array
    {
        $candidates = [
            MessageIntent::Status->value => [
                '(?:و)?(?:ال)?(?:حالة|تقدم|متبقي|احصائيات|احصائية|تقرير(?:ا|ات)?|نتائج)|كم (?:عدد|تبقي|باقي|من)',
                'status|progress|statistics|stats|metrics|report|how many|results',
            ],
            MessageIntent::Strategy->value => [
                '(?:و)?(?:ال)?(?:استراتيجية|استراتيجيه)|خطة (?:التسويق|تسويقية|للتسويق)|حملة تسويقية|تخطيط تسويقي|استهداف الجمهور',
                '(?:اعمل|جهز|عايز|داير|اريد|خطط) (?:لي )?(?:حملة|لحملة)|خطة حملة|حملة علي',
                'marketing (?:plan|strategy|campaign)|strategy|campaign plan|plan a campaign|brand positioning',
            ],
            MessageIntent::Advice->value => [
                '(?:و)?(?:ال)?(?:نصيحة|نصائح|استشارة|مساعدة)|ساعدني|ما رايك|ما هو|ما هي|ماذا (?:تقترح|تنصح)|كيف (?:ابدا|احسن|اطور|اعمل|استخدم)',
                'advice|help|recommend|recommendation|suggest|suggestion|what do you think|what (?:is|are)|how (?:can|do|should)|why',
            ],
        ];
        $matches = [];
        foreach ($candidates as $intent => $patterns) {
            if ($this->has($text, $patterns)) {
                $matches[] = MessageIntent::from($intent);
            }
        }

        return $matches;
    }

    /** @param list<string> $patterns */
    private function has(string $text, array $patterns): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])(?:'.implode('|', $patterns).')(?![\p{L}\p{N}])/u', $text) === 1;
    }
}
