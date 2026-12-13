<?php

namespace App\Http\Controllers;

use App\Models\Parliament\Person;
use App\Parliament\Sync\PortraitSync;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves member portraits from private storage (D-019). Wherever a portrait
 * is shown, the page shows the «© ParlCH» credit linking to the original.
 */
class PortraitController extends Controller
{
    public function __invoke(Person $person): StreamedResponse
    {
        $disk = Storage::disk(PortraitSync::DISK);

        abort_if($person->portrait_path === null || ! $disk->exists($person->portrait_path), 404);

        return $disk->response($person->portrait_path, "{$person->person_number}.jpg", [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
