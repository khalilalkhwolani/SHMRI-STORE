@if ($this->preview)
    <x-filament::section>
        <x-slot name="heading">نتائج التقرير ({{ count($this->preview['rows']) }} صف)</x-slot>
        <x-slot name="description">بيانات المؤسسة فقط. التصدير بصيغة CSV يشمل كل الصفوف ويُسجَّل في سجل التدقيق.</x-slot>
        <div style="overflow-x:auto;-webkit-overflow-scrolling:touch">
            <table style="width:100%;border-collapse:collapse;font-size:.875rem;min-width:36rem">
                <thead>
                    <tr>
                        @foreach ($this->preview['header'] as $heading)
                            <th style="text-align:start;padding:.625rem .5rem;border-bottom:2px solid var(--gray-200,#e5e7eb);white-space:nowrap">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse (array_slice($this->preview['rows'], 0, 100) as $row)
                        <tr @if ($loop->even) style="background:var(--gray-50,#f9fafb)" @endif>
                            @foreach ($row as $cell)
                                <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6);white-space:nowrap">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($this->preview['header']) }}" style="padding:2rem .5rem;text-align:center">
                                <strong>لا توجد بيانات مطابقة</strong>
                                <div style="margin-top:.25rem;font-size:.8125rem">غيّر الفترة أو الحالة ثم اضغط «عرض التقرير» مجددًا.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (count($this->preview['rows']) > 100)
            <p style="margin-top:.5rem;font-size:.8rem">تُعرض أول 100 صف في الجدول؛ التصدير يشمل كل الصفوف ({{ count($this->preview['rows']) }} صفًا).</p>
        @endif
    </x-filament::section>
@else
    <x-filament::section>
        <x-slot name="heading">عرض التقرير</x-slot>
        <p style="font-size:.875rem">اختر نوع التقرير والفترة أعلاه ثم اضغط «عرض التقرير» لتظهر النتائج هنا قبل التصدير.</p>
    </x-filament::section>
@endif
