<?php

use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Loaded outside the web middleware group (see bootstrap/app.php): Pixelforge
| has no session or CSRF token. Each request proves its origin with a signature.
*/

Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');
