<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Background jobs. On the server one cron line runs them all:
 *   * * * * * cd /path/to/softnite-crm && php artisan schedule:run >> /dev/null 2>&1
 */

// New IndiaMART enquiries for every Admin that saved a CRM key (IndiaMART allows one call per 5 minutes).
Schedule::command('leads:indiamart')->everyTenMinutes()->withoutOverlapping();

// AI quality score for new recorded calls (only for Admins that switched AI scoring on).
Schedule::command('calls:ai-score')->everyFifteenMinutes()->withoutOverlapping();

// Video call recordings: move finished ones to Cloudflare R2, delete those older than 15 days (crm.video.keep_days).
Schedule::command('video:clean')->everyFiveMinutes()->withoutOverlapping();

// Wallet billing: yesterday's absent / leave days back to the wallet, next agent months, holds (Services/Billing/AgentBilling).
Schedule::command('billing:daily')->dailyAt('00:20')->withoutOverlapping();

// Softnite's GST bills → Softnite's Zoho Books (only when set up in Master → Billing).
Schedule::command('billing:zoho')->everyTenMinutes()->withoutOverlapping();
