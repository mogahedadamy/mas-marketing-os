<?php

namespace App\Modules\Campaign;

/** Ordered, local-only skills. Handoffs carry a selected objective and audience, never executable actions. */
final class CampaignSkills
{
    public const VERSION = '1.0.0';

    public function assignments(string $brief): array
    {
        // One line per turn, optional saved context first. Resolve each field separately.
        $turns = array_reverse(preg_split('/\R/u', $brief, -1, PREG_SPLIT_NO_EMPTY));
        $goal = $this->strategy($turns);
        $audience = $this->audience($turns, $goal);
        $editorial = $this->editorial($audience, $goal);
        $measurement = $this->measurement($goal, $editorial);

        return [
            'strategy' => $goal,
            'audience' => $audience,
            'editorial' => $editorial,
            'measurement' => $measurement,
        ];
    }

    private function latest(array $turns, callable $extract, mixed $fallback): mixed
    {
        foreach ($turns as $line) {
            $value = $extract($line);
            if ($value !== null) {
                return $value;
            }
        }

        return $fallback;
    }

    private function strategy(array $turns): array
    {
        [$objective, $goal] = $this->latest($turns, fn (string $brief) => match (true) {
            (bool) preg_match('/مبيعات|زبائن|عملاء|اشتراكات|sales|leads?|customers?/iu', $brief)
                => ['leads', 'تحويل الاهتمام إلى استفسارات جادة عن المنتج'],
            (bool) preg_match('/تفاعل|نقاش|تعليقات|engagement|discussion/iu', $brief)
                => ['discussion', 'فتح نقاش مهني حول مشكلة محددة'],
            (bool) preg_match('/وظيف|توظيف|وظائف|hiring|recruit|career/iu', $brief)
                => ['career', 'إظهار خبرة عملية تفتح فرصًا مهنية'],
            (bool) preg_match('/وعي|انتشار|وصول|متابع|awareness|reach|followers/iu', $brief)
                => ['awareness', 'توسيع الوعي بخبرتك من خلال تجربة موثقة'],
            default => null,
        }, ['awareness', 'توسيع الوعي بخبرتك من خلال تجربة موثقة']);
        $channel = $this->latest($turns, fn (string $brief) => match (true) {
            (bool) preg_match('/انست|إنست|instagram/iu', $brief) => 'Instagram',
            (bool) preg_match('/فيس|facebook/iu', $brief) => 'Facebook',
            (bool) preg_match('/لينكد|لينك د|linkedin/iu', $brief) => 'LinkedIn',
            default => null,
        }, 'LinkedIn');

        return compact('objective', 'channel') + ['text' => "الاستراتيجية المقترحة على {$channel} — {$goal}."];
    }

    private function audience(array $turns, array $goal): array
    {
        [$segment, $question] = $this->latest($turns, fn (string $brief) => match (true) {
            (bool) preg_match('/متاجر|بقال|تجار|محلات|حساباتي|retail|store|hesabat[yi]/iu', $brief)
                => ['أصحاب المتاجر', 'كيف تراجع فرق المخزون عند إقفال اليوم؟'],
            (bool) preg_match('/برمج|مبرمج|مطور|هندس|developer|engineering|software/iu', $brief)
                => ['فرق تطوير البرمجيات', 'ما القرار التقني الذي خفّض تعقيد المنتج؟'],
            (bool) preg_match('/مؤسس|ريادة|ناشئة|founder|startup/iu', $brief)
                => ['مؤسسو المشاريع', 'كيف تختبر حاجة العميل قبل بناء الميزة؟'],
            default => null,
        }, match (true) {
            $goal['objective'] === 'career' => ['مديرو التوظيف', 'كيف ينعكس قرارك على عمل الفريق؟'],
            $goal['objective'] === 'leads' => ['العملاء المحتملون', 'أي خطوة يدوية تستهلك معظم وقتهم؟'],
            default => ['المهنيون في مجالك', 'ما المشكلة المتكررة التي حللتها مؤخرًا؟'],
        });

        return compact('segment', 'question') + ['text' => "الجمهور المقترح — {$segment}. اختبر سؤالًا واحدًا معهم قبل إعداد المحتوى."];
    }

    private function editorial(array $audience, array $goal): array
    {
        $format = $goal['channel'] === 'Instagram' ? 'سلسلة شرائح' : 'منشورًا قصيرًا';
        $action = match ($goal['objective']) {
            'leads' => 'اختم بدعوة المهتم إلى طلب عرض توضيحي.',
            'discussion' => 'اطلب من القارئ مشاركة حل آخر وسبب اختياره.',
            'career' => 'وضّح دورك الشخصي وأرفق مثالًا متاحًا للعامة.',
            default => 'اختم بدرس يستطيع القارئ تطبيقه اليوم.',
        };

        return ['format' => $format, 'text' => "التحرير — جهّز {$format} يبدأ بسؤال «{$audience['question']}» ثم اعرض موقفًا حقيقيًا والخطوات التي اتخذتها. {$action}"];
    }

    private function measurement(array $goal, array $editorial): array
    {
        $metric = match ($goal['objective']) {
            'leads' => 'عدد طلبات العرض الجادة',
            'discussion' => 'عدد التعليقات التي تضيف تجربة أو حلًا',
            'career' => 'عدد محادثات الفرص المهنية',
            default => 'عدد مرات الظهور المتاحة لك',
        };

        return ['metric' => $metric, 'format' => $editorial['format'],
            'text' => "القياس المقترح — بعد النشر اليدوي، سجّل {$metric} خلال أسبوع وقارنه بمحتوى مماثل في المدة نفسها. إن لم تتوفر مقارنة، احتفظ بالنتيجة كخط أساس."];
    }
}
