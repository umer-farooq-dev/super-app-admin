<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} — SuperApp</title>
    <meta property="og:title" content="{{ $title }} — SuperApp">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:type" content="video.other">
    @if($videoUrl)
        <meta property="og:video" content="{{ $videoUrl }}">
    @endif
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #f8fafc; display: flex; justify-content: center; padding: 24px 16px; }
        .card { max-width: 420px; width: 100%; background: #1e293b; border-radius: 16px; overflow: hidden; border: 1px solid #334155; }
        .media { background: #000; width: 100%; aspect-ratio: 9/16; max-height: 520px; object-fit: cover; }
        .body { padding: 16px; }
        .price { display: inline-block; background: #10b981; color: #022c22; font-weight: 800; padding: 4px 10px; border-radius: 8px; font-size: 14px; margin-bottom: 8px; }
        .cta { display: block; text-align: center; background: #10b981; color: #022c22; text-decoration: none; font-weight: 700; padding: 12px; border-radius: 10px; margin-top: 14px; }
    </style>
</head>
<body>
<div class="card">
    @if($videoUrl)
        <video class="media" controls playsinline autoplay muted>
            <source src="{{ $videoUrl }}">
        </video>
    @endif
    <div class="body">
        @if(!is_null($priceXof))
            <div class="price">{{ number_format($priceXof, 0) }} FCFA</div>
        @endif
        <h2 style="margin:0 0 6px 0;font-size:18px;">{{ $title }}</h2>
        <p style="margin:0;color:#cbd5e1;font-size:14px;">{{ $description }}</p>
        @if($voiceUrl)
            <audio controls style="width:100%;margin-top:12px;"><source src="{{ $voiceUrl }}"></audio>
        @endif
        <a class="cta" href="superapp://v/{{ $id }}">Open in SuperApp</a>
    </div>
</div>
</body>
</html>
