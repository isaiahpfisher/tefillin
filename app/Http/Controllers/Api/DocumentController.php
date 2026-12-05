<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\DocumentController as WebDocumentController;

/**
 * The web app's controller, answering with JSON on the API (routes/api.php).
 * Its own class so Wayfinder's generated actions for the web routes keep one
 * URL each.
 */
class DocumentController extends WebDocumentController {}
