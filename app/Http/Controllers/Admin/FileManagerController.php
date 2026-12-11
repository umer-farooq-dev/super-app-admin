<?php

namespace App\Http\Controllers\Admin;

ini_set('post_max_size', '1024M');
ini_set('upload_max_filesize', '1024M');

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FileManagerUploadRequest;
use App\Services\System\FileManagerService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\PathTraversalDetected;

/**
 * The admin gallery browser (doc section 63).
 *
 * Every path arrives base64-encoded in the URL. `FileManagerService` addresses the `public` disk,
 * whose root is the folder this screen browses, so Flysystem refuses anything above it; each action
 * here turns that refusal into a 404 instead of a stack trace. Before this, a token of
 * `base64('public/../x')` read, deleted and uploaded outside the browsable folder (D-18).
 *
 * The two `ini_set` calls stay where they were, between the namespace and the imports: they run at
 * file load and raise the upload limits for this screen. Moving them is a separate question from
 * this slice.
 */
class FileManagerController extends Controller
{
    public function __construct(
        protected FileManagerService $fileManagerService,
    ) {
    }

    public function index($folder_path = FileManagerService::ROOT_TOKEN, $storage = 'local'): View|RedirectResponse
    {
        if ($this->fileManagerService->canBrowseS3($storage)) {
            if (! $this->fileManagerService->s3Reachable($folder_path)) {
                Toastr::error(translate('messages.Something went wrong'));

                return back();
            }
        } else {
            $storage = 'local';
        }

        $page = request()->integer('page', 1);
        $search = trim((string) request('search', ''));

        try {
            $listing = $this->fileManagerService->listing($folder_path, $storage, $search, $page);
        } catch (PathTraversalDetected|CorruptedPathDetected|\UnexpectedValueException) {
            abort(404);
        }

        $decoded_path = base64_decode($folder_path);

        return view('admin-views.file-manager.index', [
            'data' => $this->fileManagerService->paginate($listing, $page, request()->url(), request()->query()),
            'folder_path' => $folder_path,
            'storage' => $storage,
            'search' => $search,
            'crumbs' => $this->fileManagerService->pathCrumbs($decoded_path, $storage),
            'parent_token' => $this->fileManagerService->parentFolderToken($decoded_path),
            'folder_count' => $listing['folder_count'],
            'file_count' => $listing['file_count'],
        ]);
    }

    public function upload(FileManagerUploadRequest $request): RedirectResponse
    {
        if ($request->disk === 's3' && ! $request->path) {
            Toastr::warning(translate('messages.Go to a specific folder to upload files to the storage bucket').' (S3)');

            return back();
        }

        try {
            if ($request->hasfile('images')) {
                $this->fileManagerService->uploadImages($request->file('images'), $request->disk, $request->path);
            }

            if ($request->hasfile('file')) {
                $this->fileManagerService->uploadArchive($request->file('file'), $request->disk, $request->path);
            }
        } catch (PathTraversalDetected|CorruptedPathDetected) {
            abort(404);
        }

        Toastr::success(translate('messages.Image uploaded successfully'));

        return back()->with('success', translate('messages.Image uploaded successfully'));
    }

    public function download($file_name, $storage = 'public')
    {
        try {
            $file = $this->fileManagerService->downloadable($file_name, $storage);
        } catch (PathTraversalDetected|CorruptedPathDetected) {
            abort(404);
        }

        // Was `return false;` -- an empty 200 for a file that is not there.
        if (! $file) {
            abort(404);
        }

        [$disk, $path] = $file;

        return $disk->download($path);
    }

    public function destroy($file_path): RedirectResponse
    {
        try {
            $deleted = $this->fileManagerService->delete($file_path);
        } catch (PathTraversalDetected|CorruptedPathDetected) {
            abort(404);
        }

        // The old version reported success even when it had deleted nothing.
        if (! $deleted) {
            Toastr::error(translate('messages.Something went wrong'));

            return back();
        }

        Toastr::success(translate('Deleted successfully'));

        return back()->with('success', translate('Deleted successfully'));
    }
}
