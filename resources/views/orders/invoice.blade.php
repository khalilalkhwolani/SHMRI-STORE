<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="referrer" content="no-referrer">
    <title>مستند طلب {{ $order->public_reference }}</title>
    <style>
        body { font-family: sans-serif; margin: 2rem; color: #1a1a1a; }
        table { width: 100%; border-collapse: collapse; margin: 1rem 0; }
        th, td { border: 1px solid #ccc; padding: .5rem; text-align: right; }
        .notice { border: 2px dashed #b45309; padding: 1rem; background: #fffbeb; }
        .muted { color: #666; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <h1>مستند طلب {{ $order->public_reference }}</h1>
    @unless ($invoiceReady)
        <p class="notice"><strong>مستند طلب تجريبي/إداري — ليس فاتورة ضريبية</strong> ولا فاتورة إلكترونية
        معتمدة لدى هيئة الزكاة والضريبة والجمارك (ZATCA). بيانات المؤسسة الضريبية غير مهيأة/معتمدة بعد.</p>
    @else
        <p class="notice">مستند طلب — إصدار الفاتورة الإلكترونية المعتمدة يتطلب تكامل ZATCA واعتماد المؤسسة،
        وهو غير مفعّل في هذا النظام بعد.</p>
    @endunless

    <p>
        <strong>{{ $settings['legal_name'] ?? $settings['store_name'] ?? '' }}</strong><br>
        <span class="muted">السجل التجاري: {{ $settings['commercial_registration'] ?? 'غير مهيأ — بانتظار بيانات المؤسسة' }}</span><br>
        <span class="muted">الرقم الضريبي: {{ $settings['tax_number'] ?? 'غير مهيأ — بانتظار بيانات المؤسسة' }}</span><br>
        <span class="muted">العنوان: {{ $settings['invoice_address'] ?? $settings['contact_address'] ?? 'غير مهيأ' }}</span>
    </p>

    <p>العميل: {{ $order->guest_name }} — {{ $order->guest_phone }}<br>
    التاريخ: {{ $order->created_at?->format('Y-m-d H:i') }} — الحالة: {{ \App\Models\Order::STATUS_LABELS[$order->status] ?? $order->status }}</p>

    <table>
        <thead><tr><th>SKU</th><th>المنتج</th><th>الوحدة</th><th>سعر الوحدة</th><th>الكمية</th><th>الإجمالي</th></tr></thead>
        <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td>{{ $item->sku }}</td><td>{{ $item->name }}</td><td>{{ $item->unit_label }}</td>
                <td>{{ $item->unit_price }}</td><td>{{ $item->quantity }}</td><td>{{ $item->line_total }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <p>
        المجموع الفرعي: {{ $order->subtotal }} {{ $order->currency }}<br>
        رسوم التوصيل: {{ $order->shipping_fee }} {{ $order->currency }}<br>
        الضريبة{{ $order->tax_rate_percent ? ' ('.$order->tax_rate_percent.'%)' : '' }}: {{ $order->tax_amount }} {{ $order->currency }}
        {{ $order->prices_include_tax ? '(مشمولة في الأسعار)' : '' }}<br>
        <strong>الإجمالي: {{ $order->total }} {{ $order->currency }}</strong>
    </p>
    <button class="no-print" onclick="window.print()">طباعة</button>
</body>
</html>
