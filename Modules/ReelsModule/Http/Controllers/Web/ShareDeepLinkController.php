<?php

namespace Modules\ReelsModule\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Modules\Classifieds\Entities\ClassifiedListing;
use Modules\ReelsModule\Entities\LiveStream;
use Modules\ReelsModule\Entities\Reel;

class ShareDeepLinkController extends Controller
{
    public function showVideo($id)
    {
        $reel = Reel::find($id);
        $listing = $reel ? null : ClassifiedListing::with('category')->find($id);

        abort_if(! $reel && ! $listing, 404);

        $title = $reel?->title ?? $listing?->title ?? 'SuperApp Video';
        $description = $listing?->description ?? 'Watch & buy on SuperApp Burkina Faso';
        $videoUrl = $reel?->hls_url ?? $reel?->video_full_url ?? $listing?->video_full_url;
        $voiceUrl = $listing?->voice_note_full_url;
        $priceXof = $listing?->price;

        return view('reelsmodule::web.share_video', compact(
            'id',
            'title',
            'description',
            'videoUrl',
            'voiceUrl',
            'priceXof'
        ));
    }

    public function showLive($id)
    {
        $stream = LiveStream::with('pinnedItems')->findOrFail($id);

        return view('reelsmodule::web.share_live', compact('stream'));
    }
}
