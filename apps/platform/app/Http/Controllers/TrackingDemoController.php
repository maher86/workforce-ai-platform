<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TrackingDemoController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless(app()->environment('local') && config('tracking.demo') && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true), 404);
    }

    public function show(Request $request): Response
    {
        $this->guard($request);
        $path = storage_path('app/tracking-demo/demo.json');
        abort_unless(is_file($path), 404);
        $contents = file_get_contents($path);
        if ($contents === false) {
            abort(404);
        }
        $demo = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);

        return Inertia::render('demo/tracking', ['demo' => $demo]);
    }

    public function video(Request $request): BinaryFileResponse
    {
        $this->guard($request);
        $path = storage_path('app/tracking-demo/demo.mp4');
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'video/mp4', 'Cache-Control' => 'no-store, private']);
    }
}
