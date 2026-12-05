<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

abstract class Controller
{
    /**
     * A page for the browser, or the same data as JSON for the API, which the
     * Raycast extension uses (routes/api.php).
     *
     * @param  array<string, mixed>  $props
     */
    protected function page(Request $request, string $component, array $props): Response|JsonResponse
    {
        return $request->is('api/*')
            ? response()->json($props)
            : Inertia::render($component, $props);
    }
}
