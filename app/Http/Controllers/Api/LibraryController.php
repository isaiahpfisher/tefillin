<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\LibraryController as WebLibraryController;

/**
 * The web app's controller, answering with JSON on the API (routes/api.php).
 * Its own class so Wayfinder's generated actions for the web routes keep one
 * URL each.
 */
class LibraryController extends WebLibraryController {}
