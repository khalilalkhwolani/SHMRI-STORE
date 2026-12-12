@if ($this->preview)
    <x-filament::section>
        <x-slot name="heading">نتائج التقرير ({{ count($this->preview['rows']) }} صف)</x-slot>
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.875rem">
                <thead>
                    <tr>
                        @foreach ($this->preview['header'] as $heading)
                            <th style="text-align:start;padding:.5rem;border-bottom:1px solid var(--gray-200,#e5e7eb)">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse (array_slice($this->preview['rows'], 0, 100) as $row)
                        <tr>
                            @foreach ($row as $cell)
                                <td style="padding:.5rem;border-bottom:1px solid var(--gray-100,#f3f4f6)">{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($this->preview['header']) }}" style="padding:.5rem">لا توجد بيانات مطابقة للفلاتر.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if (count($this->preview['rows']) > 100)
            <p style="margin-top:.5rem;font-size:.8rem">تُعرض أول 100 صف؛ التصدير يشمل كل الصفوف.</p>
        @endif
    </x-filament::section>
@endif
