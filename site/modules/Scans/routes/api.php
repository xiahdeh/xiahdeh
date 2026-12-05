<?php

use Illuminate\Support\Facades\Route;
use Modules\Scans\Http\Controllers\EngineWebhookController;

// Called by the scan engine, server to server, when a visitor's scan is finished: /api/v1/webhooks/engine.
Route::post('/webhooks/engine', EngineWebhookController::class)->name('webhook');
