@php
    $report = $this->result ?? $this->preview;
    $executed = $this->result !== null;
    $createCount = $report ? collect($report['rows'])->where('action', 'create')->count() : 0;
@endphp

@if ($report)
    <x-filament::section>
        <x-slot name="heading">
            {{ $executed ? 'نتيجة تنفيذ الاستيراد' : 'نتيجة فحص الملف' }}@if ($this->previewFileName) — «{{ $this->previewFileName }}»@endif
        </x-slot>
        <x-slot name="description">
            @if ($executed)
                أُنشئ {{ $report['created'] }} منتجًا كمسودة بوحدات بيع بانتظار اعتماد المؤسسة، وتُخطي {{ $report['skipped'] }} موجودًا دون أي تعديل، ورُفض {{ $report['rejected'] }} صفًا. إعادة استيراد الملف نفسه لا تكرر المنتجات.
            @else
                لم تُكتب أي بيانات بعد. سيُنشأ {{ $createCount }} منتجًا كمسودة، وسيُتخطى {{ $report['skipped'] }} موجودًا دون أي تعديل، ورُفض {{ $report['rejected'] }} صفًا. بعد مراجعة الجدول اضغط «تنفيذ الاستيراد» أعلى الصفحة.
            @endif
        </x-slot>

        @if (! empty($report['warnings']))
            <div style="margin-bottom:1rem;padding:.75rem 1rem;border:1px solid var(--warning-300,#fcd34d);background:var(--warning-50,#fffbeb);border-radius:.5rem;font-size:.875rem">
                <strong>تنبيهات مطابقة محتملة مع منتجات حالية (لا دمج تلقائي):</strong>
                <ul style="margin:.5rem 0 0;padding-inline-start:1.25rem">
                    @foreach ($report['warnings'] as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="overflow-x:auto;-webkit-overflow-scrolling:touch">
            <table style="width:100%;border-collapse:collapse;font-size:.875rem;min-width:52rem">
                <thead>
                    <tr>
                        @foreach (['الصف', 'المنتج', 'التصنيف', 'SKU', 'وحدات البيع والأسعار', 'صورة', 'الحالة'] as $heading)
                            <th style="text-align:start;padding:.625rem .5rem;border-bottom:2px solid var(--gray-200,#e5e7eb);white-space:nowrap">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['rows'] as $row)
                        <tr @if ($loop->even) style="background:var(--gray-50,#f9fafb)" @endif>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6)">{{ $row['row'] }}</td>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6);font-weight:600">{{ $row['name'] !== '' ? $row['name'] : '—' }}</td>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6);white-space:nowrap">{{ $row['category'] !== '' ? $row['category'] : '—' }}</td>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6);white-space:nowrap" dir="ltr">{{ $row['sku'] }}</td>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6)">
                                @forelse ($row['units'] as $unit)
                                    <div style="white-space:nowrap">
                                        {{ $unit['name'] }} ({{ $unit['kind'] === 'wholesale' ? 'جملة' : 'تجزئة' }})
                                        — {{ $unit['price'] !== null ? $unit['price'].' ر.س' : 'بلا سعر مكتوب' }}
                                        @if (! empty($unit['contains_label'])) · تحتوي {{ $unit['contains_label'] }} @endif
                                        @if ($unit['kind'] === 'wholesale')
                                            · {{ $unit['conversion_factor'] !== null ? 'معامل التحويل '.$unit['conversion_factor'] : 'معامل التحويل غير مكتوب في الملف' }}
                                        @endif
                                    </div>
                                @empty
                                    —
                                @endforelse
                            </td>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6);white-space:nowrap">{{ $row['has_image'] ? 'نعم' : 'لا' }}</td>
                            <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6)">
                                @if ($row['action'] === 'create')
                                    <span style="display:inline-block;padding:.125rem .5rem;border-radius:999px;background:var(--success-100,#dcfce7);color:var(--success-800,#166534);font-weight:600;white-space:nowrap">{{ $executed ? 'أُنشئ كمسودة' : 'سيُنشأ كمسودة' }}</span>
                                @elseif ($row['action'] === 'skip-existing')
                                    <span style="display:inline-block;padding:.125rem .5rem;border-radius:999px;background:var(--gray-100,#f3f4f6);color:var(--gray-700,#374151);font-weight:600;white-space:nowrap">{{ $executed ? 'موجود — تُخطي' : 'موجود — سيُتخطى' }}</span>
                                @else
                                    <span style="display:inline-block;padding:.125rem .5rem;border-radius:999px;background:var(--danger-100,#fee2e2);color:var(--danger-800,#991b1b);font-weight:600;white-space:nowrap">مرفوض</span>
                                    @foreach ($row['errors'] as $error)
                                        <div style="margin-top:.25rem;color:var(--danger-700,#b91c1c)">{{ $error }}</div>
                                    @endforeach
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="padding:2rem .5rem;text-align:center">
                                <strong>لا توجد صفوف منتجات في الملف</strong>
                                <div style="margin-top:.25rem;font-size:.8125rem">تأكد أن الملف يحمل صف عناوين ثم صفوف المنتجات، وارفعه من جديد.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if (! $executed && ($report['valid'] ?? 0) === 0)
            <p style="margin-top:.75rem;font-size:.875rem">لا توجد صفوف صالحة للتنفيذ في هذا الملف؛ صحّح الصفوف المرفوضة وارفعه من جديد.</p>
        @endif
    </x-filament::section>
@else
    <x-filament::section>
        <x-slot name="heading">خطوات الاستيراد</x-slot>
        <ol style="margin:0;padding-inline-start:1.25rem;font-size:.875rem;line-height:1.9">
            <li>ارفع ملف الكتالوج بصيغة xlsx أو csv.</li>
            <li>اضغط «فحص الملف وعرض النتائج» لعرض كل صف: ما سيُنشأ، وما هو موجود وسيُتخطى، وما رُفض وأسباب رفضه — دون كتابة أي بيانات.</li>
            <li>بعد مراجعة النتيجة اضغط «تنفيذ الاستيراد». المنتجات الجديدة مسودات بوحدات بيع بانتظار اعتماد المؤسسة، والموجود لا يُعدَّل ولا يُكرَّر عند إعادة الاستيراد.</li>
        </ol>
    </x-filament::section>
@endif
