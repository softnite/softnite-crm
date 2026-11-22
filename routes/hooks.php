<?php

use App\Http\Controllers\Webhooks\FacebookWebhookController;
use App\Http\Controllers\Webhooks\IvrWebhookController;
use App\Http\Controllers\Webhooks\LeadWebhookController;
use App\Http\Controllers\Webhooks\OperatorWebhookController;
use App\Http\Controllers\Webhooks\RazorpayWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Webhooks — called by other companies' servers, not by people. No login, no session, no CSRF.
 * {token} = the Admin's secret webhook token (tenants.webhook_token); it also tells us which Admin it is.
 */

// Operator call updates: /hooks/vi/{token}/dial | attended | post | missed  (GET or POST)
Route::match(['get', 'post'], 'hooks/{operator}/{token}/{event}', OperatorWebhookController::class)
    ->where(['operator' => '[a-z]+', 'event' => 'dial|attended|post|missed'])
    ->middleware('throttle:600,1');

// The operator's IVR asks what the caller hears next and who to ring
Route::match(['get', 'post'], 'hooks/ivr/{token}', IvrWebhookController::class)->middleware('throttle:600,1');

// Facebook lead forms: GET = Facebook checks the URL, POST = a new lead
Route::get('hooks/facebook/{token}', [FacebookWebhookController::class, 'verify']);
Route::post('hooks/facebook/{token}', [FacebookWebhookController::class, 'receive'])->middleware('throttle:300,1');

// JustDial lead push, and any other service (Privyr, Zapier, website forms)
Route::match(['get', 'post'], 'hooks/justdial/{token}', [LeadWebhookController::class, 'justdial'])->middleware('throttle:300,1');
Route::post('hooks/leads/{token}', [LeadWebhookController::class, 'generic'])->middleware('throttle:300,1');
Route::post('hooks/google/{token}', [LeadWebhookController::class, 'google'])->middleware('throttle:300,1');

// Razorpay: wallet payments (Softnite's own Razorpay account, checked by signature).
Route::post('hooks/razorpay', RazorpayWebhookController::class)->middleware('throttle:120,1');
