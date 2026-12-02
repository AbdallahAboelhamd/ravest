<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Admin\Models\Faq;
use Modules\Admin\Models\Policy;

class ContentSeeder extends Seeder
{
    /**
     * Seed FAQ + policy content. Idempotent: re-running updates the same
     * rows (FAQs keyed by category+question_ar, policies by slug+version).
     */
    public function run(): void
    {
        foreach ($this->faqs() as $i => $faq) {
            Faq::query()->updateOrCreate(
                ['category' => $faq['category'], 'question_ar' => $faq['question_ar']],
                [
                    'question_en' => $faq['question_en'],
                    'answer_ar' => $faq['answer_ar'],
                    'answer_en' => $faq['answer_en'],
                    'sort_order' => $i,
                    'is_active' => true,
                ]
            );
        }

        foreach ($this->policies() as $policy) {
            Policy::query()->updateOrCreate(
                ['slug' => $policy['slug'], 'version' => $policy['version']],
                [
                    'title_ar' => $policy['title_ar'],
                    'title_en' => $policy['title_en'],
                    'content_ar' => $policy['content_ar'],
                    'content_en' => $policy['content_en'],
                    'published_at' => now(),
                    'effective_from' => now(),
                    'is_current' => true,
                    'audience' => $policy['audience'] ?? 'all',
                ]
            );
        }
    }

    /** @return array<int, array{category: string, question_ar: string, question_en: string, answer_ar: string, answer_en: string}> */
    private function faqs(): array
    {
        return [
            // ── مواعيد الاستلام والتوصيل ──────────────────────────────
            [
                'category' => 'pickup_delivery',
                'question_ar' => 'إيه مواعيد استلام الغسيل من البيت؟',
                'question_en' => 'What are the pickup hours from home?',
                'answer_ar' => 'الاستلام من بيتك متاح من 8 صباحاً حتى 10 مساءً يومياً. بعد ما تؤكد طلبك، بن assign أقرب سائق متاح وبيبعتلك إشعار بموعد الوصول المتوقع.',
                'answer_en' => 'Home pickup is available daily from 8 AM to 10 PM. Once you confirm your order, we assign the nearest available driver and notify you of the expected arrival.',
            ],
            [
                'category' => 'pickup_delivery',
                'question_ar' => 'التوصيل للبيت بياخد قد إيه؟',
                'question_en' => 'How long does home delivery take?',
                'answer_ar' => 'بعد ما المغسلة تجهز طلبك (غسيل + كي)، السائق بيتعين تلقائياً ويوصلك في نفس اليوم. وقت التجهيز بيعتمد على حجم الطلب وخدماته.',
                'answer_en' => 'Once the laundry finishes your order (wash + iron), a driver is assigned automatically and delivers the same day. Turnaround depends on order size and services.',
            ],
            [
                'category' => 'pickup_delivery',
                'question_ar' => 'أقدر أختار موعد معين للاستلام أو التوصيل؟',
                'question_en' => 'Can I schedule a specific pickup/delivery time?',
                'answer_ar' => 'أيوه — وقت إنشاء الطلب فيه حقل الموعد المفضل (scheduled_at). بنحاول نلبيه حسب توفر السائقين، ولو متاحش بنرجعلك بأقرب وقت.',
                'answer_en' => 'Yes — the order form has a preferred time field (scheduled_at). We try to honour it based on driver availability and suggest the nearest slot otherwise.',
            ],
            // ── الدفع والمحفظة ────────────────────────────────────────
            [
                'category' => 'payment',
                'question_ar' => 'أدفع إزاي؟',
                'question_en' => 'How do I pay?',
                'answer_ar' => 'بتدفع رسوم المنصة (platform fee) أونلاين عند إنشاء الطلب ببطاقة بنكية/محفظة إلكترونية. الباقي بتدفعه كاش للسائق عند الاستلام — وبتدفع للسائق كمان رسوم التوصيل.',
                'answer_en' => 'You pay the platform fee online when creating the order by bank card or e-wallet. The rest is paid in cash to the driver on pickup — including the delivery fee.',
            ],
            [
                'category' => 'payment',
                'question_ar' => 'إيه رسوم المنصة وبتتحسب إزاي؟',
                'question_en' => 'What is the platform fee and how is it calculated?',
                'answer_ar' => 'رسوم المنصة مبلغ ثابت صغير بيظهر في ملخص الطلب قبل التأكيد. الباقي (سعر الغسيل + التوصيل) بيتحسب من أسعار المغسلة ومنطقة عنوانك.',
                'answer_en' => 'The platform fee is a small fixed amount shown in the order summary before you confirm. The rest (laundry price + delivery) is calculated from the laundry prices and your address zone.',
            ],
            [
                'category' => 'payment',
                'question_ar' => 'لو الطلب اتلغى هرجع فلوسي؟',
                'question_en' => 'Will I get my money back if the order is cancelled?',
                'answer_ar' => 'لو ألغيت قبل ما السائق يوصل للاستلام، رسوم المنصة بترجع تلقائياً على نفس وسيلة الدفع. الكاش ما بتدفعوش غير لما السائق يوصل فعلاً.',
                'answer_en' => 'If you cancel before the driver reaches pickup, the platform fee is refunded automatically to the same payment method. You never pay cash until the driver actually arrives.',
            ],
            // ── الغسيل والخدمات ───────────────────────────────────────
            [
                'category' => 'washing',
                'question_ar' => 'إيه الخدمات المتاحة؟',
                'question_en' => 'What services are available?',
                'answer_ar' => 'غسيل، كي، غسيل + كي، تنظيف جاف (dry cleaning)، وخدمات إضافية حسب كل مغسلة — زي معطرات أو معالجة خاصة. شوف خدمات كل مغسلة من صفحة تفاصيلها.',
                'answer_en' => 'Wash, iron, wash + iron, dry cleaning, and extras depending on each laundry — such as perfumes or special treatments. See each laundry page for its services.',
            ],
            [
                'category' => 'washing',
                'question_ar' => 'إزاي أعرف سعر طلبي قبل ما أؤكده؟',
                'question_en' => 'How do I know my order price before confirming?',
                'answer_ar' => 'ملخص الطلب بيحسب السعر التقديري من عدد القطع وخدماتها قبل التأكيد. بعد ما المغسلة تستلم الغسيل الفعلي، ممكن يظهر تعديل سعر لو الكميات مختلفة — وبتوافق أو ترفض عليه.',
                'answer_en' => 'The order summary shows an estimated price based on item counts and services before you confirm. After the laundry weighs/inspects the actual items, a price adjustment may appear for your approval or rejection.',
            ],
            [
                'category' => 'washing',
                'question_ar' => 'هل ملابسي بتتلخبط مع عملاء تانيين؟',
                'question_en' => 'Will my clothes get mixed with other customers?',
                'answer_ar' => 'لأ — كل طلب ليه كيس/تغليف خاص برقم طلبك، والسائق بيستلم بـ pickup code من 6 أرقام، والتسليم بيتم بـ delivery code.',
                'answer_en' => 'No — every order is packed separately with your order number. The driver picks up using a 6-digit pickup code and delivers using a delivery code.',
            ],
            // ── عام ──────────────────────────────────────────────────
            [
                'category' => 'general',
                'question_ar' => 'إزاي أضيف عنوان جديد؟',
                'question_en' => 'How do I add a new address?',
                'answer_ar' => 'من صفحة حسابي → العناوين المحفوظة → إضافة عنوان. اكتب اسم المنطقة بدقة عشان نظام التوصيل يقدر يحسب رسومها.',
                'answer_en' => 'Go to My Account → Saved Addresses → Add Address. Enter the district name accurately so delivery fees can be calculated.',
            ],
            [
                'category' => 'general',
                'question_ar' => 'التطبيق بيشتغل على iOS وAndroid؟',
                'question_en' => 'Does the app work on iOS and Android?',
                'answer_ar' => 'أيوه — التطبيق متاح على المنصتين بنفس المميزات.',
                'answer_en' => 'Yes — the app is available on both platforms with the same features.',
            ],
        ];
    }

    /** @return array<int, array{slug: string, version: string, audience?: string, title_ar: string, title_en: string, content_ar: string, content_en: string}> */
    private function policies(): array
    {
        return [
            [
                'slug' => 'terms',
                'version' => '1.0',
                'audience' => 'all',
                'title_ar' => 'الشروط والأحكام',
                'title_en' => 'Terms & Conditions',
                'content_ar' => <<<'TXT'
بمجرد تسجيلك أو استخدامك لتطبيق رافست، أنت توافق على الشروط التالية:

1. الخدمة: منصة تربط العملاء بمغاسل وخدمات توصيل الغسيل. المنصة وسيط ولا تملك المغاسل.
2. الطلبات: السعر المعروض تقديري؛ السعر النهائي يتحدد بعد فحص المغسلة للفعليات وقد يتطلب موافقتك على تعديل.
3. الدفع: رسوم المنصة تُدفع إلكترونياً. باقي المبلغ (سعر الغسيل + التوصيل) يُدفع نقداً للسائق.
4. الإلغاء: يمكن إلغاء الطلب في المراحل المبكرة مع استرداد رسوم المنصة. بعد استلام السائق للغسيل قد تُطبق رسوم إلغاء.
5. التلف أو الفقد: أي تلف أو فقد يُبلَّغ خلال 48 ساعة من التسليم مع صور، وتُراجع الشكوى من فريق الدعم.
6. الاستخدام المقبول: ممنوع استخدام الخدمة لأغراض غير قانونية.
7. التعديلات: قد نحدّث هذه الشروط؛ استمرارك في الاستخدام يعني قبول النسخة الجديدة.
TXT,
                'content_en' => <<<'TXT'
By registering or using the Ravest app you agree to the following:

1. Service: Ravest is a marketplace connecting customers with laundries and delivery drivers. The platform is an intermediary and does not own the laundries.
2. Orders: Displayed prices are estimates; the final price is set after the laundry inspects the actual items and may require your approval of an adjustment.
3. Payment: The platform fee is paid online. The remainder (laundry + delivery) is paid in cash to the driver.
4. Cancellation: Orders may be cancelled in early stages with a platform-fee refund. After driver pickup, cancellation fees may apply.
5. Lost/damaged items: Report any loss or damage within 48 hours of delivery with photos; our support team will review.
6. Acceptable use: The service may not be used for unlawful purposes.
7. Changes: We may update these terms; continued use means acceptance of the new version.
TXT,
            ],
            [
                'slug' => 'privacy',
                'version' => '1.0',
                'audience' => 'all',
                'title_ar' => 'سياسة الخصوصية',
                'title_en' => 'Privacy Policy',
                'content_ar' => <<<'TXT'
نلتزم بحماية بياناتك الشخصية:

1. البيانات التي نجمعها: الاسم، البريد الإلكتروني، رقم الهاتف، العناوين، سجل الطلبات، موقعك أثناء التتبع فقط.
2. الموقع: يُستخدم لتعيين أقرب مغسلة/سائق وعرض التتبع. لا يُشارك موقعك مع أي طرف ثالث.
3. بيانات السائق: تُحفظ آخر نقطة موقع لمدة 7 أيام فقط ثم تُحذف تلقائياً.
4. لا نبيع بياناتك: لا تُباع أو تُؤجر بياناتك لأي جهة.
5. حقوقك: يمكنك تحديث بياناتك من صفحة حسابي، وطلب حذف حسابك عبر الدعم.
6. الأمان: كلمات المرور مشفّرة، والاتصال محمي بـ HTTPS.
TXT,
                'content_en' => <<<'TXT'
We are committed to protecting your personal data:

1. Data we collect: name, email, phone, addresses, order history, and your location only during tracking.
2. Location: used to assign the nearest laundry/driver and show tracking. Never shared with third parties.
3. Driver data: the latest location is kept for 7 days only, then deleted automatically.
4. No selling: your data is never sold or rented.
5. Your rights: update your data in My Account, or request account deletion via support.
6. Security: passwords are hashed and all traffic is protected by HTTPS.
TXT,
            ],
            [
                'slug' => 'driver_customer_conduct',
                'version' => '1.0',
                'audience' => 'driver',
                'title_ar' => 'سياسة التعامل مع العميل',
                'title_en' => 'Customer Conduct Policy',
                'content_ar' => <<<'TXT'
سياسة التعامل مع العميل كسائق في رافست:

1. الاحترافية: التعامل مع العميل بأدب واحترام في جميع مراحل الطلب.
2. المظهر: ارتداء ملابس لائقة والحفاظ على نظافة المركبة.
3. المواعيد: الالتزام بوقت الاستلام والتوصيل المتفق عليه.
4. الكاش: تحصيل المبلغ المستحق من العميل فقط وعدم طلب أي مبالغ إضافية.
5. الممتلكات: الحفاظ على أمان أغراض العميل وتسليمها بحالة جيدة.
6. التواصل: استخدام قناة الدعم الرسمية لأي استفسار — ممنوع التواصل outside التطبيق للأغراض الشخصية.
7. المخالفات: أي إساءة للعميل تؤدي لإيقاف الحساب ومراجعة الإدارة.
TXT,
                'content_en' => <<<'TXT'
Customer conduct policy for Ravest drivers:

1. Professionalism: treat customers politely and respectfully at every stage.
2. Appearance: wear appropriate clothing and keep the vehicle clean.
3. Punctuality: stick to the agreed pickup and delivery times.
4. Cash: collect only the amount due from the customer — never ask for extra.
5. Property: keep customer items safe and return them in good condition.
6. Communication: use the official support channel for questions — no off-platform personal contact.
7. Violations: any abuse toward a customer leads to account suspension pending review.
TXT,
            ],
            [
                'slug' => 'driver_earnings',
                'version' => '1.0',
                'audience' => 'driver',
                'title_ar' => 'سياسة أرباح المندوب',
                'title_en' => 'Driver Earnings Policy',
                'content_ar' => <<<'TXT'
سياسة أرباح المندوب في رافست:

1. مصدر الأرباح: أجرة كل مشوار (استلام/توصيل) = رسوم المنطقة المحددة للطلب، وتُخصم من الكاش الذي تحصّله من العميل.
2. التسليم للمغسلة: بعد استلامك للكاش، تحتفظ برسوم المشوارين ويسلّم الباقي للمغسلة — يظهر المبلغ المستحق في إيصال الاستلام.
3. عدم تأخر التسوية: تسليم الكاش للمغسلة فور الاستلام جزء من واجباتك.
4. الشفافية: يمكنك مراجعة أرباحك في صفحة "أرباحي" — كل عملية مرتبطة برقم الطلب.
5. الخسائر: المنصة غير مسؤولة عن الخسارة النقدية بسبب خطأ في تحصيل المبلغ — تحقق من المبلغ قبل التسليم.
6. التعديلات: قد تتغير رسوم المناطق بإشعار مسبق من الإدارة.
TXT,
                'content_en' => <<<'TXT'
Driver earnings policy for Ravest:

1. Earnings source: each leg's fare (pickup/delivery) equals the order's zone fees, deducted from the cash you collect from the customer.
2. Laundry handover: after collecting cash, keep both leg fees and hand the remainder to the laundry — the due amount shows on the receipt.
3. No delayed settlement: handing cash to the laundry immediately is part of your duties.
4. Transparency: review your earnings on the Earnings page — every entry is tied to an order number.
5. Losses: the platform is not responsible for cash loss caused by miscounting — verify the amount before handover.
6. Changes: zone fees may change with prior notice from management.
TXT,
            ],
        ];
    }
}
