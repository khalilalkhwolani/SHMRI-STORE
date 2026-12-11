# SHMRI Design System v1

## الهوية
- Primary Green: `#008B49`
- Dark Green: `#006638`
- Charcoal: `#222321`
- Muted Text: `#66736D`
- Background: `#F5F7F6`
- White: `#FFFFFF`
- Border: `#E2E8E5`
- Arabic: IBM Plex Sans Arabic
- English: Inter

## قواعد الواجهة
- Arabic-first وRTL.
- Mobile-first.
- أقصى عرض للمحتوى: 1240–1280px.
- وحدة المسافة: 4px.
- سلم المسافات: 4، 8، 12، 16، 20، 24، 32، 40، 48، 64، 80px.
- Radius الحقول: 8px؛ البطاقات: 12px.
- ارتفاع التحكم المستهدف: 44–48px.
- حدود خفيفة وظلال محدودة.
- استخدام CSS logical properties حيث يلزم.
- احترام `prefers-reduced-motion`.

## مكونات المتجر
Header، Search، Main Navigation، Product Card، Category Tile، Buttons، Form Fields، Breadcrumbs، Flash Message، Empty State، Product Detail، Inquiry Form، Pagination، Footer.

## مكونات الإدارة
تعتمد على Filament 5 مع اللون الأساسي الأخضر، اللغة العربية، وموارد منفصلة للمنتجات والتصنيفات والاستفسارات والصفحات والبنرات.

## الوصول
- مؤشر Focus واضح.
- Labels ظاهرة للحقول.
- لا تعتمد الحالة على اللون وحده.
- روابط وأزرار واضحة.
- لا يوجد تمرير أفقي غير مقصود في الواجهة.
- صور المنتجات تتضمن نصًا بديلًا من اسم المنتج.

الألوان والخطوط مستمدة من دليل الهوية المضمن. الاختبار الفعلي للتباين والأجهزة يجب إجراؤه بعد تثبيت الاعتماديات وتشغيل المتجر.
