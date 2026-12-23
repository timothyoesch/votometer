<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Parliament\Person;
use App\Parliament\Sync\PortraitSync;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portraits for the public pages (D-109), rate-limited. Every page that
 * shows one also shows «© ParlCH» with a link to the original (D-019).
 */
class PortraitController extends Controller
{
    public function __invoke(int $personNumber): StreamedResponse
    {
        $person = Person::query()->where('person_number', $personNumber)->firstOrFail();
        $disk = Storage::disk(PortraitSync::DISK);

        abort_if($person->portrait_path === null || ! $disk->exists($person->portrait_path), 404);

        return $disk->response($person->portrait_path, "{$person->person_number}.jpg", [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
}
