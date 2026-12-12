{{-- Live preview of each selectable store font, in its own typeface.
     Preview families load only on this settings page, never storefront. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700;800&family=Almarai:wght@400;700;800&family=Cairo:wght@400;700;800&family=Alexandria:wght@400;700;800&family=IBM+Plex+Sans+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-bottom:8px">
    @foreach (\App\Services\StoreSettings::FONTS as $font)
        <div style="border:1px solid rgba(128,128,128,.35);border-radius:12px;padding:14px 16px">
            <div style="font-family:'{{ $font['family'] }}',sans-serif;font-weight:800;font-size:20px;line-height:1.5">{{ $font['label'] }}</div>
            <div style="font-family:'{{ $font['family'] }}',sans-serif;font-size:16px;line-height:1.9">مستلزمات أعمالك، في مكان واحد</div>
            <div style="font-family:'{{ $font['family'] }}',sans-serif;font-size:14px;opacity:.75">توصيل مجاني فوق 500 ر.س — الحمدانية والرحيلي وأبحر والريان</div>
        </div>
    @endforeach
</div>
