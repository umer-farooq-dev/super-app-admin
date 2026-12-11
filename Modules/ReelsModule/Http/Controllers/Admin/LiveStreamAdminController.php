<?php

namespace Modules\ReelsModule\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Modules\ReelsModule\Entities\LiveStream;

class LiveStreamAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $streams = LiveStream::withCount('pinnedItems')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20);

        return view('reelsmodule::admin.live.index', compact('streams', 'status'));
    }

    public function kill(Request $request, $id)
    {
        $stream = LiveStream::findOrFail($id);
        $stream->update([
            'status' => 'killed_by_admin',
            'ended_at' => now(),
            'kill_reason' => $request->input('kill_reason', 'Terminated by SuperApp Admin'),
        ]);

        Toastr::success(translate('messages.Live stream terminated'));

        return back();
    }
}
