<?php

namespace Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Employee\Entities\Employee;
use Modules\Employee\Entities\ProfileRequest;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Employee photos live on a private disk. A size is sent only to a signed link (made for the
 * pages that show it), except the signature size: mail recipients load it from the signature,
 * so it is public at a path made of the photo's random id.
 */
class EmployeePhotoController extends Controller
{
    public function show(Request $request, string $uuid, string $conversion): BinaryFileResponse
    {
        if ($conversion !== 'signature') {
            abort_unless($request->hasValidRelativeSignature(), 403);
        }

        $media = Media::query()
            ->where('uuid', $uuid)
            ->where('model_type', (new Employee)->getMorphClass())
            ->where('collection_name', 'photo')
            ->firstOrFail();

        $path = $conversion === 'original' ? $media->getPath() : $media->getPath($conversion);

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $conversion === 'original' ? $media->mime_type : 'image/jpeg',
            'Cache-Control' => $conversion === 'signature' ? 'public, max-age=86400' : 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The photo an employee proposed, for its reviewer and the employee: signed links only.
     */
    public function proposed(Request $request, string $uuid): BinaryFileResponse
    {
        abort_unless($request->hasValidRelativeSignature(), 403);

        $media = Media::query()
            ->where('uuid', $uuid)
            ->where('model_type', (new ProfileRequest)->getMorphClass())
            ->where('collection_name', 'photo')
            ->firstOrFail();

        abort_unless(is_file($media->getPath()), 404);

        return response()->file($media->getPath(), [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, max-age=1800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
