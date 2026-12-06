<?php

namespace App\Support;

use App\Models\Incident;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams an uploaded incident file from the private disk. Photos filed before
 * the switch to private storage are still on the public disk, so both are
 * checked in that order.
 */
final class IncidentMedia
{
    /**
     * @param  string  $column  Either photo_path or voice_audio_path.
     */
    public static function response(Incident $incident, string $column): StreamedResponse
    {
        $path = $incident->{$column};

        abort_unless(is_string($path) && $path !== '', 404, __('No file was uploaded for this incident.'));

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path);
            }
        }

        abort(404, __('The file is no longer available.'));
    }
}
