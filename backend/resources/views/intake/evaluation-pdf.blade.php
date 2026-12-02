<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 42px 44px 48px; }
        body { font-family: 'DejaVu Sans', sans-serif; color: #1b2a2a; font-size: 11px; line-height: 1.6; }
        .brand { color: #127a79; font-size: 10px; letter-spacing: 2px; }
        h1 { color: #127a79; font-size: 23px; line-height: 1.3; margin: 12px 0; }
        .meta { color: #627572; font-size: 10px; margin-bottom: 24px; }
        h2 { font-size: 12px; margin: 22px 0 8px; page-break-after: avoid; }
        h3 { font-size: 11px; margin: 12px 0 2px; page-break-after: avoid; }
        .answer { white-space: pre-wrap; overflow-wrap: break-word; margin: 0 0 10px; }
        .advice { background: #e5f5ec; padding: 12px 14px; margin: 0 0 18px; }
        .advice.acute { background: #fbe9e5; }
        .quote { font-style: italic; background: #eafbf9; padding: 8px 12px; margin: 0 0 8px; }
        ul { margin: 4px 0 0 16px; padding: 0; }
    </style>
</head>
<body>
    <p class="brand">{{ config('app.brand_name') }} | EQUIBOOST</p>
    <h1>{{ $title }}</h1>
    <p class="meta">{{ $meta }}</p>
    @if ($sections)
        @if ($advice)
            <div class="advice">
                <strong>Advies: {{ ($advice['final'] ?? $advice['computed']) === 'follow_up' ? 'Vervolgtraject aanbevolen' : 'Paard is stabiel' }}</strong>
                ({{ $advice['final'] ? 'bevestigd door therapeut' : 'automatisch berekend, nog niet bevestigd' }})
                @if ($advice['improvements'])<div>{{ $advice['improvements'] }}</div>@endif
                @if ($advice['reasons'])<ul>@foreach ($advice['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>@endif
            </div>
            @if ($advice['acute'])<div class="advice acute"><strong>Let op:</strong> de eigenaar meldt een acute klacht (zie veranderingen).</div>@endif
        @endif
        @foreach ($sections as $section)
            <h2>{{ $section['title'] }}</h2>
            @if ($section['quote'])<div class="quote">Bij de start: “{{ $section['quote'] }}”@if ($section['start']) · ernst bij de start: {{ $section['start'] }}@endif</div>@endif
            @foreach ($section['items'] as $item)
                <h3>{{ $item['label'] }}</h3>
                <p class="answer">{{ $item['value'] }}</p>
            @endforeach
        @endforeach
    @else
        @foreach ($questions as $key => $question)
            <h2>{{ $loop->iteration }}. {{ $question }}</h2>
            <p class="answer">{{ $answers[$key] ?? 'Niet ingevuld' }}</p>
        @endforeach
    @endif
</body>
</html>
