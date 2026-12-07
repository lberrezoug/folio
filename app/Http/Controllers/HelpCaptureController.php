<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Help\UserGuide;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the user guide screenshots. Reserved to full accounts
 * (logged in and two-factor authentication configured); the name is validated by
 * the route and by the controller, never concatenated as is into a path.
 */
class HelpCaptureController
{
    public function __invoke(Request $request, string $name): BinaryFileResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->hasMfa(), 403);
        abort_unless(preg_match('/^'.UserGuide::CAPTURE_PATTERN.'$/', $name) === 1, 404);

        $path = base_path(UserGuide::CAPTURES.'/'.$name);

        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
