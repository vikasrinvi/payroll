<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

/**
 * Saves an uploaded image (profile photo, company logo) under public/uploads/<folder> and gives its path.
 * The extension comes from the file content, never from the uploaded name (x.php is not saved as .php).
 * If the server cannot write the file (folder permissions), the form shows a clear message on the field
 * instead of "Server Error".
 */
class PublicUpload
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public static function image(UploadedFile $file, string $folder, string $prefix, string $field, string $fallback = 'jpg'): string
    {
        $extension = in_array($file->extension(), self::IMAGE_EXTENSIONS, true) ? $file->extension() : $fallback;
        $fileName = $prefix . '-' . time() . '.' . $extension;
        $directory = public_path('uploads/' . $folder);

        try {
            if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
                throw new FileException("Unable to create the \"{$directory}\" directory.");
            }
            $file->move($directory, $fileName);
        } catch (FileException $e) {
            Log::error($e->getMessage(), ['folder' => $directory]);

            throw ValidationException::withMessages([$field => __('messages.upload.not_saved')]);
        }

        return 'uploads/' . $folder . '/' . $fileName;
    }
}
