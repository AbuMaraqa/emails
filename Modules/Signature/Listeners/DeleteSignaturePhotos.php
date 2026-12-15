<?php

namespace Modules\Signature\Listeners;

use Modules\Employee\Entities\Employee;
use Modules\Signature\Http\Controllers\SignatureImageController;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A photo that is removed or replaced takes its signature images with it (made on request by
 * Employee::signaturePhotoPath): medialibrary deletes only the files it made itself. Runs before
 * the row goes, so the photo's folder is empty when medialibrary comes to delete it.
 */
class DeleteSignaturePhotos
{
    public function handle(Media $media): void
    {
        if ($media->model_type !== (new Employee)->getMorphClass() || $media->collection_name !== 'photo') {
            return;
        }

        foreach (SignatureImageController::SHAPES as $shape) {
            $path = Employee::signaturePhotoFile($media, $shape);

            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
