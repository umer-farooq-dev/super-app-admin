<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $stream->title }} — SuperApp Live</title>
    <meta property="og:title" content="{{ $stream->title }} — SuperApp Live">
    <meta property="og:description" content="Watch live selling on SuperApp Burkina Faso">
    <style>
        body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f172a; color: #f8fafc; display: flex; justify-content: center; padding: 24px 16px; }
        .card { max-width: 440px; width: 100%; background: #1e293b; border-radius: 16px; padding: 18px; border: 1px solid #334155; }
        .badge { display: inline-block; background: #ef4444; color: #fff; font-weight: 700; font-size: 12px; padding: 3px 9px; border-radius: 99px; }
        .pinned { background: #0f172a; border: 1px solid #334155; border-radius: 10px; padding: 10px 12px; margin-top: 8px; display: flex; justify-content: space-between; }
        .cta { display: block; text-align: center; background: #10b981; color: #022c22; text-decoration: none; font-weight: 700; padding: 12px; border-radius: 10px; margin-top: 16px; }
    </style>
</head>
<body>
<div class="card">
    <span class="badge">{{ strtoupper($stream->status) }}</span>
    <h2 style="margin:10px 0 4px 0;">{{ $stream->title }}</h2>
    <p style="margin:0 0 12px 0;color:#94a3b8;font-size:13px;">Channel: {{ $stream->channel_name }}</p>
    @foreach($stream->pinnedItems as $item)
        <div class="pinned">
            <span>{{ ucfirst($item->item_type) }} #{{ $item->item_id }}</span>
            @if(!is_null($item->pinned_price))
                <strong style="color:#34d399;">{{ number_format($item->pinned_price, 0) }} FCFA</strong>
            @endif
        </div>
    @endforeach
    <a class="cta" href="superapp://l/{{ $stream->id }}">Join Live in SuperApp</a>
</div>
</body>
</html>
